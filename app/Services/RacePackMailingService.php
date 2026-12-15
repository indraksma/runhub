<?php

namespace App\Services;

use App\Jobs\SendRacePackAnnouncement;
use App\Models\Event;
use App\Models\RacePackMailing;
use App\Models\Registration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use LogicException;

class RacePackMailingService
{
    public function registrations(Event $event, bool $verifiedOnly = false): Builder
    {
        return Registration::query()
            ->whereRelation('raceCategory', 'event_id', $event->id)
            ->when($verifiedOnly, fn (Builder $query) => $query->where('status', 'verified'));
    }

    public function preview(Event $event, ?array $registrationIds, bool $verifiedOnly = false): array
    {
        $draft = $this->draft($event, $this->recipients($event, $registrationIds, $verifiedOnly));
        if ($draft['body'] === '') {
            throw ValidationException::withMessages(['mailing' => 'Simpan informasi pengambilan race pack di Edit Event terlebih dahulu.']);
        }
        if ($draft['count'] === 0) {
            throw ValidationException::withMessages(['mailing' => $verifiedOnly
                ? 'Belum ada peserta terverifikasi untuk event ini.'
                : 'Belum ada pendaftar untuk pengiriman ini.']);
        }

        if ($registrationIds !== null && $draft['count'] !== count($registrationIds)) {
            throw ValidationException::withMessages(['mailing' => 'Sebagian pendaftar pilihan sudah tidak tersedia untuk event ini.']);
        }

        return $draft + ['html' => app(RacePackDescription::class)->render($draft['body'], $draft['body_is_html'])];
    }

    public function confirm(Event $event, string $token, ?array $preview): RacePackMailing
    {
        $connection = $event->getConnection();

        return $connection->transaction(function () use ($event, $token, $preview, $connection): RacePackMailing {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);
            $existing = $event->racePackMailings()->where('confirmation_token', $token)->first();
            if ($existing) {
                return $existing;
            }

            if ($preview === null || $preview['token'] !== $token || now()->timestamp >= $preview['expires_at']) {
                throw ValidationException::withMessages(['mailing' => 'Konfirmasi kedaluwarsa. Buat pratinjau baru.']);
            }

            $recipients = $this->recipients($event, $preview['registration_ids'], $preview['verified_only'] ?? false, lock: true);
            $draft = $this->draft($event, $recipients);
            if ($draft['fingerprint'] !== $preview['fingerprint']) {
                throw ValidationException::withMessages(['mailing' => 'Isi pengumuman atau daftar penerima berubah. Tinjau kembali sebelum mengirim.']);
            }

            $queue = Queue::connection('database');
            if ($queue->getDatabase() !== $connection) {
                throw new LogicException('Race pack mailings require the database queue to use the application database.');
            }

            $mailing = $event->racePackMailings()->create([
                'confirmation_token' => $token,
                'subject' => $draft['subject'],
                'body' => $draft['body'],
                'body_is_html' => $draft['body_is_html'],
            ]);
            foreach ($recipients as $registration) {
                $recipient = $mailing->recipients()->create([
                    'registration_id' => $registration->id,
                    'email' => $registration->participant_email,
                ]);
                $queue->push((new SendRacePackAnnouncement($recipient->id))->beforeCommit());
            }

            return $mailing;
        }, 3);
    }

    private function recipients(Event $event, ?array $registrationIds, bool $verifiedOnly, bool $lock = false): Collection
    {
        return $this->registrations($event, $verifiedOnly)
            ->when($registrationIds !== null, fn (Builder $query) => $query->whereIntegerInRaw('id', $registrationIds))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->orderBy('id')
            ->get(['id', 'participant_email']);
    }

    private function draft(Event $event, Collection $recipients): array
    {
        $subject = 'Pengambilan Race Pack | '.str_replace(["\r", "\n"], ' ', $event->name);
        $body = trim((string) $event->racepack_information);
        $bodyIsHtml = (bool) $event->racepack_information_is_html;

        return [
            'subject' => $subject,
            'body' => $body,
            'body_is_html' => $bodyIsHtml,
            'count' => $recipients->count(),
            'fingerprint' => hash('sha256', json_encode([$subject, $body, $bodyIsHtml, $recipients->toArray()], JSON_THROW_ON_ERROR)),
        ];
    }
}
