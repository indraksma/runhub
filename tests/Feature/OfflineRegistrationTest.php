<?php

namespace Tests\Feature;

use App\Jobs\SendRegistrationEmail;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class OfflineRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_records_paid_registration_after_closure_and_two_independent_emails_are_sent(): void
    {
        $event = $this->event();
        $category = $event->categories()->sole();
        $tier = $category->pricingTiers()->create([
            'name' => 'Early Bird',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'price' => 120000,
            'quota' => 1,
        ]);
        $category->registrations()->create([
            'participant_name' => 'Peserta Online',
            'participant_email' => 'online@example.test',
            'invoice_number' => 'INV-ONLINE',
            'bib_number' => 'R0001',
            'pricing_tier_id' => $tier->id,
            'status' => 'verified',
            'amount' => 120000,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $formUrl = route('admin.events.offline-registrations.create', $event);
        $this->actingAs($admin)->get(route('admin.registrations.index', ['event_id' => $event->id]))
            ->assertOk()->assertSee('href="'.$formUrl.'"', false);
        $form = $this->get($formUrl)
            ->assertOk()->assertSee('Nominal yang diterima')->assertSee($category->name);
        $data = array_replace($this->data($event), ['submission_token' => $form->viewData('submissionToken')]);
        $store = route('admin.events.offline-registrations.store', $event);
        $response = $this->post($store, $data)->assertSessionHasNoErrors();

        $registration = Registration::where('offline_submission_token', $data['submission_token'])->sole();
        $list = route('admin.registrations.index', ['event_id' => $event->id, 'search' => $registration->invoice_number]);
        $response->assertRedirect($list);
        $this->assertSame('verified', $registration->status);
        $this->assertSame('R0002', $registration->bib_number);
        $this->assertSame('150000.00', $registration->amount);
        $this->assertSame('offline@example.test', $registration->participant_email);
        $this->assertSame('M', $registration->jersey_size);
        $this->assertNull($registration->pricing_tier_id);
        $this->assertNotNull($registration->verified_at);
        $this->assertDatabaseHas('payments', [
            'registration_id' => $registration->id,
            'method' => 'offline',
            'status' => 'verified',
            'verified_by' => $admin->id,
            'event_payment_account_id' => null,
            'proof_path' => null,
        ]);
        $this->assertNotNull($registration->latestPayment->verified_at);

        $this->post($store, $data)->assertRedirect($list);
        $this->assertDatabaseCount('registrations', 2);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('jobs', 2);
        $this->get($list)->assertOk()->assertSee('Email bukti pembayaran')->assertSee('Dalam antrean');
        $this->get(route('admin.events.racepack.index', $event))->assertOk()->assertSee($registration->invoice_number);

        foreach (DB::table('jobs')->orderBy('id')->pluck('payload') as $payload) {
            $job = unserialize(json_decode($payload, true)['data']['command']);
            $this->assertInstanceOf(SendRegistrationEmail::class, $job);
            $this->assertSame($registration->id, $job->registrationId);
            $job->handle();
        }

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);
        $invoice = $messages[0]->getOriginalMessage();
        $receipt = $messages[1]->getOriginalMessage();
        $this->assertSame('offline@example.test', $invoice->getTo()[0]->getAddress());
        $this->assertSame('offline@example.test', $receipt->getTo()[0]->getAddress());
        $this->assertStringContainsString('Pembayaran offline sudah diterima lunas.', $invoice->getHtmlBody());
        $this->assertStringNotContainsString('Selesaikan pembayaran', $invoice->getHtmlBody());
        $this->assertCount(1, $invoice->getAttachments());
        $this->assertSame('invoice-'.$registration->invoice_number.'.pdf', $invoice->getAttachments()[0]->getFilename());
        $this->assertStringContainsString('Bukti pembayaran pendaftaran', $receipt->getSubject());
        foreach ([$registration->participant_name, $registration->invoice_number, 'R0002', 'Rp 150.000', $category->name, $event->name, 'Bawa KTP.'] as $text) {
            $this->assertStringContainsString($text, $receipt->getHtmlBody());
        }
        $this->assertDatabaseCount('notification_logs', 2);
        $this->get($list)->assertOk()->assertSee('Berhasil dikirim');

        auth()->guard()->logout();
        $this->post(route('registrations.lookup.submit'), [
            'invoice_number' => $registration->invoice_number,
            'participant_email' => 'offline@example.test',
        ])->assertRedirect(route('registrations.show', $registration));
        $this->get(route('registrations.show', $registration))
            ->assertOk()->assertSee('Pembayaran terverifikasi.')->assertDontSee('Kirim bukti pembayaran');
        $this->get(route('registrations.invoice', $registration))
            ->assertDownload('invoice-'.$registration->invoice_number.'.pdf');
        $this->assertStringContainsString('LUNAS', view('pdf.invoice', compact('registration'))->render());
    }

    public function test_offline_registration_requires_admin_and_an_eligible_event(): void
    {
        $event = $this->event();
        $form = route('admin.events.offline-registrations.create', $event);
        $store = route('admin.events.offline-registrations.store', $event);
        $this->get($form)->assertRedirect(route('login'));
        $this->post($store, $this->data($event))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'finance']));
        $this->get($form)->assertForbidden();
        $this->post($store, $this->data($event))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach (['draft', 'archived'] as $status) {
            $event->update(['status' => $status]);
            $this->get($form)->assertNotFound();
            $this->from($form)->post($store, $this->data($event))->assertSessionHasErrors('category_id');
        }
        $this->assertDatabaseEmpty('registrations');
        $this->assertDatabaseEmpty('jobs');
    }

    public function test_offline_registration_validates_payment_category_and_jersey_and_still_checks_quota(): void
    {
        $event = $this->event('published', quota: 1);
        $otherEvent = $this->event('closed');
        $form = route('admin.events.offline-registrations.create', $event);
        $store = route('admin.events.offline-registrations.store', $event);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $data = $this->data($event);

        $this->get(route('registrations.create', $event))->assertNotFound();
        $this->from($form)->post($store, array_replace($data, ['category_id' => $otherEvent->categories()->sole()->id]))
            ->assertSessionHasErrors('category_id');
        $this->from($form)->post($store, array_replace($data, ['amount' => '12.50', 'payment_received' => '0', 'jersey_size' => null]))
            ->assertSessionHasErrors(['amount', 'payment_received', 'jersey_size']);
        $this->assertDatabaseEmpty('registrations');

        $this->post($store, $data)->assertSessionHasNoErrors();
        $this->from($form)->post($store, $this->data($event))->assertSessionHasErrors('category_id');
        $this->assertDatabaseCount('registrations', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('jobs', 2);
    }

    public function test_queue_failure_rolls_back_payment_registration_and_email_jobs(): void
    {
        $event = $this->event();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $store = route('admin.events.offline-registrations.store', $event);
        $data = $this->data($event);

        Events::listen(JobQueueing::class, function (JobQueueing $event): void {
            if ($event->job instanceof SendRegistrationEmail && $event->job->type === 'verified') {
                throw new RuntimeException('Queue unavailable');
            }
        });

        $this->post($store, $data)->assertServerError();
        $this->assertDatabaseEmpty('registrations');
        $this->assertDatabaseEmpty('payments');
        $this->assertDatabaseEmpty('jobs');

        Events::forget(JobQueueing::class);
        $this->post($store, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('registrations', ['bib_number' => 'R0001']);
        $this->assertDatabaseCount('jobs', 2);
    }

    public function test_admin_can_see_an_individual_email_failure(): void
    {
        $event = $this->event();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('admin.events.offline-registrations.store', $event), $this->data($event))
            ->assertSessionHasNoErrors();
        $registration = Registration::sole();
        (new SendRegistrationEmail($registration->id, 'invoice'))->handle();

        Mail::shouldReceive('to')->once()->with($registration->participant_email)->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('Transport unavailable'));
        try {
            (new SendRegistrationEmail($registration->id, 'verified'))->handle();
            $this->fail('Expected the receipt email to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Transport unavailable', $exception->getMessage());
        }

        $this->assertDatabaseHas('notification_logs', ['registration_id' => $registration->id, 'type' => 'invoice', 'status' => 'sent']);
        $this->assertDatabaseHas('notification_logs', ['registration_id' => $registration->id, 'type' => 'verified', 'status' => 'failed']);
        $this->get(route('admin.registrations.index', ['event_id' => $event->id]))
            ->assertOk()->assertSee('Berhasil dikirim')->assertSee('Gagal');
    }

    private function event(string $status = 'closed', int $quota = 2): Event
    {
        $event = Event::create([
            'name' => 'Test Run',
            'slug' => 'test-run-'.Str::random(6),
            'location' => 'Jakarta',
            'event_date' => now()->addDay(),
            'registration_opens_at' => now()->subWeek(),
            'registration_closes_at' => now()->subDay(),
            'status' => $status,
            'bib_prefix' => 'R',
            'racepack_information' => 'Bawa KTP.',
        ]);
        $event->categories()->create([
            'name' => '5K',
            'quota' => $quota,
            'base_price' => 200000,
            'includes_jersey' => true,
        ]);

        return $event;
    }

    private function data(Event $event): array
    {
        return [
            'category_id' => $event->categories()->sole()->id,
            'participant_name' => 'Peserta Offline',
            'nickname' => 'Runner',
            'participant_email' => 'OFFLINE@EXAMPLE.TEST',
            'phone' => '08123',
            'birth_date' => '1995-01-01',
            'gender' => 'male',
            'blood_type' => 'O',
            'emergency_contact_name' => 'Sari',
            'emergency_contact_phone' => '08999',
            'jersey_size' => 'M',
            'amount' => '150000',
            'payment_received' => '1',
            'submission_token' => (string) Str::uuid(),
        ];
    }
}
