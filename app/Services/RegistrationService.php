<?php

namespace App\Services;

use App\Contracts\PaymentService;
use App\Jobs\SendRegistrationEmail;
use App\Models\Event;
use App\Models\PricingTier;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use LogicException;

class RegistrationService
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly PaymentVerificationService $verification,
    ) {}

    public function register(RaceCategory $category, array $data): Registration
    {
        return DB::transaction(function () use ($category, $data) {
            $category = RaceCategory::query()->lockForUpdate()->with('event')->findOrFail($category->id);
            if (! $category->event->isRegistrationOpen()) {
                throw ValidationException::withMessages(['category_id' => 'Pendaftaran event sedang tidak dibuka.']);
            }
            $this->ensureCategoryHasQuota($category);

            $tier = $category->pricingTiers()
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now())
                ->orderByDesc('starts_at')
                ->lockForUpdate()
                ->first();
            if ($tier?->quota !== null) {
                $tierReserved = Registration::query()
                    ->where('pricing_tier_id', $tier->id)
                    ->whereNotIn('status', ['rejected', 'cancelled'])
                    ->count();
                if ($tierReserved >= $tier->quota) {
                    throw ValidationException::withMessages(['category_id' => 'Kuota tier harga ini sudah penuh.']);
                }
            }
            $registration = $this->createRegistration($category, $data, $tier, $tier?->price ?? $category->base_price);
            $this->payments->create($registration);
            SendRegistrationEmail::dispatch($registration->id, 'invoice');

            return $registration;
        });
    }

    public function registerOffline(Event $event, array $data, User $admin): Registration
    {
        $connection = $event->getConnection();
        $token = $data['submission_token'];

        try {
            return $connection->transaction(function () use ($event, $data, $admin, $connection, $token): Registration {
                $event = Event::query()->lockForUpdate()->findOrFail($event->id);
                $category = $event->categories()->lockForUpdate()->findOrFail($data['category_id']);
                $existing = $this->findOfflineSubmission($event, $token);
                if ($existing) {
                    return $existing;
                }
                if (! $event->allowsOfflineRegistration()) {
                    throw ValidationException::withMessages(['category_id' => 'Event ini tidak menerima pendaftaran susulan.']);
                }

                $this->ensureCategoryHasQuota($category);
                if ($category->includes_jersey && blank($data['jersey_size'] ?? null)) {
                    throw ValidationException::withMessages(['jersey_size' => 'Ukuran jersey wajib dipilih untuk kategori ini.']);
                }

                $queue = Queue::connection('database');
                if ($queue->getDatabase() !== $connection) {
                    throw new LogicException('Offline registration emails require the database queue to use the application database.');
                }

                $registration = $this->createRegistration($category, $data, null, $data['amount'], $token);
                $payment = $this->payments->createOffline($registration);
                $this->verification->approve($payment, $admin, notify: false);

                foreach (['invoice', 'verified'] as $type) {
                    $queue->push((new SendRegistrationEmail($registration->id, $type))->beforeCommit());
                }

                return $registration->refresh();
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->findOfflineSubmission($event, $token) ?? throw $exception;
        }
    }

    private function findOfflineSubmission(Event $event, string $token): ?Registration
    {
        $existing = Registration::query()->with('raceCategory')->where('offline_submission_token', $token)->first();
        if ($existing && $existing->raceCategory->event_id !== $event->id) {
            throw ValidationException::withMessages(['submission_token' => 'Buka formulir baru untuk event ini.']);
        }

        return $existing;
    }

    private function ensureCategoryHasQuota(RaceCategory $category): void
    {
        if ($category->quota !== null
            && $category->registrations()->whereNotIn('status', ['rejected', 'cancelled'])->count() >= $category->quota) {
            throw ValidationException::withMessages(['category_id' => 'Kuota kategori ini sudah penuh.']);
        }
    }

    private function createRegistration(RaceCategory $category, array $data, ?PricingTier $tier, string|int $amount, ?string $offlineToken = null): Registration
    {
        return $category->registrations()->create([
            'participant_name' => $data['participant_name'],
            'nickname' => $data['nickname'],
            'participant_email' => $data['participant_email'],
            'participant_phone' => $data['phone'],
            'birth_date' => $data['birth_date'],
            'gender' => $data['gender'],
            'blood_type' => $data['blood_type'],
            'emergency_contact_name' => $data['emergency_contact_name'],
            'emergency_contact_phone' => $data['emergency_contact_phone'],
            'pricing_tier_id' => $tier?->id,
            'invoice_number' => $this->invoiceNumber(),
            'status' => 'pending_payment',
            'amount' => $amount,
            'jersey_size' => $category->includes_jersey ? ($data['jersey_size'] ?? null) : null,
            'additional_data' => $data['additional_data'] ?? null,
            'offline_submission_token' => $offlineToken,
        ]);
    }

    private function invoiceNumber(): string
    {
        do {
            $number = 'INV-'.now()->format('ymd').'-'.strtoupper(str()->random(6));
        } while (Registration::where('invoice_number', $number)->exists());

        return $number;
    }
}
