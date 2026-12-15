<?php

namespace Tests\Feature;

use App\Jobs\SendRacePackAnnouncement;
use App\Mail\RacePackAnnouncementMail;
use App\Mail\RegistrationStatusMail;
use App\Models\Event;
use App\Models\RaceCategory;
use App\Models\RacePackMailRecipient;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RacePackAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_controls_the_escaped_announcement_on_both_public_pages(): void
    {
        $event = $this->event();
        $this->get(route('home'))->assertOk()->assertDontSee('id="race-pack-announcement"', false);
        $edit = route('admin.events.edit', $event);
        $update = route('admin.events.update', $event);
        $eventData = $event->only(['name', 'slug', 'location', 'status', 'event_date', 'registration_opens_at', 'registration_closes_at']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get($edit)->assertOk()->assertSee('Kirim email race pack');
        $this->from($edit)->put($update, $eventData + ['show_racepack_announcement' => '1'])
            ->assertSessionHasErrors('racepack_information');
        $this->from($edit)->put($update, $eventData + [
            'show_racepack_announcement' => '1',
            'racepack_information' => "<b>Sabtu</b>\nBawa KTP.",
        ])->assertSessionHasNoErrors()->assertRedirect($edit);
        $event->refresh();
        $this->assertTrue($event->show_racepack_announcement);
        $version = $event->racepack_announcement_revision;

        foreach ([route('home'), route('events.show', $event)] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('id="race-pack-announcement"', false)
                ->assertSee($version)
                ->assertSee('&lt;b&gt;Sabtu&lt;/b&gt;', false)
                ->assertDontSee('<b>Sabtu</b>', false);
        }

        $this->post(route('admin.events.clone', $event))->assertRedirect();
        $clone = Event::where('status', 'draft')->sole();
        $this->assertFalse($clone->show_racepack_announcement);
        $clone->update(['show_racepack_announcement' => true]);
        $this->get(route('events.show', $clone))->assertOk()->assertDontSee('id="race-pack-announcement"', false);

        $event->update(['racepack_information' => 'Minggu']);
        $this->assertNotSame($version, $event->racepack_announcement_revision);
    }

    public function test_rich_description_keeps_safe_links_and_formatting_in_the_modal_and_emails(): void
    {
        $event = $this->event();
        $registration = $this->registration($event->categories()->sole(), ['status' => 'verified']);
        $edit = route('admin.events.edit', $event);
        $update = route('admin.events.update', $event);
        $data = $event->only(['name', 'slug', 'location', 'status', 'event_date', 'registration_opens_at', 'registration_closes_at']) + [
            'show_racepack_announcement' => '1',
        ];
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get($edit)->assertOk()->assertSee('name="racepack_information_html"', false);

        $this->from($edit)->put($update, $data + ['racepack_information_html' => '<div><br>&nbsp;</div>'])
            ->assertSessionHasErrors('racepack_information');
        $this->from($edit)->put($update, $data + [
            'racepack_information_html' => '<div><strong>Lokasi</strong> <a href="https://maps.example.test" onclick="unsafe()">Lihat peta</a>.'
                .' Cadangan (https://example.test/peta?a=1&amp;b=2). <a href="javascript:unsafe()">Rute</a></div><script>unsafe()</script>',
        ])->assertSessionHasNoErrors();
        $event->refresh();
        $this->assertTrue($event->racepack_information_is_html);
        $this->assertStringNotContainsString('unsafe()', $event->racepack_information);

        $map = '<a href="https://maps.example.test">Lihat peta</a>';
        $backup = '<a href="https://example.test/peta?a=1&amp;b=2">https://example.test/peta?a=1&amp;b=2</a>';
        foreach ([route('home'), route('events.show', $event), route('registrations.show', $registration)] as $page) {
            $this->get($page)->assertOk()->assertSee('<strong>Lokasi</strong>', false)
                ->assertSee($map, false)->assertSee($backup, false)->assertDontSee('unsafe()', false);
        }
        $this->assertStringContainsString($map, (new RegistrationStatusMail($registration, 'verified'))->render());

        $preview = $this->post(route('admin.events.racepack.preview', $event), ['mode' => 'all'])->assertOk()->assertSee($map, false);
        $this->post(route('admin.events.racepack.send', $event), ['token' => $preview->viewData('token')])->assertSessionHasNoErrors();
        $mailing = $event->racePackMailings()->sole();
        $this->assertTrue($mailing->body_is_html);
        $this->get(route('admin.events.racepack.show', [$event, $mailing]))->assertOk()->assertSee($backup, false);
        (new SendRacePackAnnouncement($mailing->recipients()->sole()->id))->handle();
        $body = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString($map, $body);
        $this->assertStringContainsString($backup, $body);
    }

    public function test_existing_plain_descriptions_link_urls_and_keep_html_like_text_literal(): void
    {
        $event = $this->event();
        $event->update([
            'show_racepack_announcement' => true,
            'racepack_information' => "<b>Petunjuk</b>\nPeta: https://maps.example.test/lokasi.",
        ]);

        $this->get(route('home'))->assertOk()
            ->assertSee('&lt;b&gt;Petunjuk&lt;/b&gt;', false)
            ->assertSee('<a href="https://maps.example.test/lokasi">https://maps.example.test/lokasi</a>.', false);
    }

    public function test_admin_can_append_and_remove_race_pack_images_and_publish_an_image_only_announcement(): void
    {
        $disk = Storage::fake('public');
        $event = $this->event();
        $edit = route('admin.events.edit', $event);
        $update = route('admin.events.update', $event);
        $data = $event->only(['name', 'slug', 'location', 'status', 'event_date', 'registration_opens_at', 'registration_closes_at']) + [
            'show_racepack_announcement' => '1',
            'racepack_information' => null,
        ];
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->from($edit)->put($update, $data + [
            'racepack_images' => [UploadedFile::fake()->image('jadwal.jpg'), UploadedFile::fake()->image('lokasi.png')],
        ])->assertSessionHasNoErrors()->assertRedirect($edit);
        $event->refresh();
        [$schedule, $location] = $event->racepack_image_paths;
        $version = $event->racepack_announcement_revision;
        $disk->assertExists([$schedule, $location]);

        $this->get($edit)->assertOk()->assertSee('name="racepack_images[]"', false)->assertSee($disk->url($schedule));
        foreach ([route('home'), route('events.show', $event)] as $page) {
            $this->get($page)->assertOk()->assertSee('detail-modal race-pack-modal')
                ->assertSeeInOrder([$disk->url($schedule), $disk->url($location)]);
        }

        $this->from($edit)->put($update, $data + [
            'racepack_images' => [UploadedFile::fake()->image('persyaratan.png')],
            'remove_racepack_images' => [$schedule],
        ])->assertSessionHasNoErrors();
        $event->refresh();
        [$retained, $requirements] = $event->racepack_image_paths;
        $this->assertSame($location, $retained);
        $this->assertNotSame($version, $event->racepack_announcement_revision);
        $disk->assertMissing($schedule);
        $disk->assertExists([$location, $requirements]);

        $this->from($edit)->put($update, $data + [
            'remove_racepack_images' => [$location, $requirements],
        ])->assertSessionHasErrors('racepack_information');
        $disk->assertExists([$location, $requirements]);
        $this->assertSame([$location, $requirements], $event->fresh()->racepack_image_paths);
    }

    public function test_admin_can_reorder_saved_and_new_images_without_losing_unlisted_images(): void
    {
        $disk = Storage::fake('public');
        $event = $this->event();
        $edit = route('admin.events.edit', $event);
        $update = route('admin.events.update', $event);
        $data = $event->only(['name', 'slug', 'location', 'status', 'event_date', 'registration_opens_at', 'registration_closes_at']) + [
            'show_racepack_announcement' => '1',
        ];
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->from($edit)->put($update, $data + [
            'racepack_images' => [
                UploadedFile::fake()->image('jadwal.jpg'), UploadedFile::fake()->image('lokasi.png'), UploadedFile::fake()->image('peta.png'),
            ],
        ])->assertSessionHasNoErrors();
        $event->refresh();
        [$schedule, $location, $map] = $event->racepack_image_paths;
        $version = $event->racepack_announcement_revision;

        $this->from($edit)->put($update, $data + [
            'racepack_image_order' => [$location, 'new:1', 'another-event.png', $schedule, 'new:0'],
            'racepack_images' => [UploadedFile::fake()->image('kontak.png', 100, 100), UploadedFile::fake()->image('persyaratan.png', 200, 100)],
            'remove_racepack_images' => [$schedule],
        ])->assertSessionHasNoErrors();

        $paths = $event->fresh()->racepack_image_paths;
        $this->assertCount(4, $paths);
        $this->assertSame($location, $paths[0]);
        $this->assertSame($map, $paths[3]);
        $disk->assertExists($paths);
        $this->assertSame(200, getimagesize($disk->path($paths[1]))[0]);
        $this->assertSame(100, getimagesize($disk->path($paths[2]))[0]);
        $disk->assertMissing($schedule);
        $this->assertNotSame($version, $event->fresh()->racepack_announcement_revision);

        $this->from($edit)->put($update, $data + ['racepack_image_order' => array_reverse($paths)])
            ->assertSessionHasNoErrors();
        $urls = array_map($disk->url(...), array_reverse($paths));
        $this->get($edit)->assertOk()->assertSeeInOrder($urls);
        $this->get(route('home'))->assertOk()->assertSeeInOrder($urls);
        $this->get(route('events.show', $event))->assertOk()->assertSeeInOrder($urls);
        $this->assertCount(4, $disk->allFiles());
    }

    public function test_event_creation_validates_uploads_and_clones_own_separate_images(): void
    {
        $disk = Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $reference = $this->event('reference', 'draft');
        $data = array_replace(
            $reference->only(['name', 'slug', 'location', 'status', 'event_date', 'registration_opens_at', 'registration_closes_at']),
            ['slug' => 'with-images'],
        );

        $this->from(route('admin.events.create'))->post(route('admin.events.store'), $data + [
            'racepack_images' => [UploadedFile::fake()->create('poster.pdf', 10, 'application/pdf'), UploadedFile::fake()->image('large.jpg')->size(4097)],
        ])->assertSessionHasErrors(['racepack_images.0', 'racepack_images.1']);
        $this->assertSame([], $disk->allFiles());

        $this->post(route('admin.events.store'), $data + [
            'racepack_images' => [UploadedFile::fake()->image('poster.png')],
        ])->assertSessionHasNoErrors();
        $event = Event::where('slug', 'with-images')->sole();
        [$source] = $event->racepack_image_paths;

        $this->post(route('admin.events.clone', $event))->assertRedirect();
        $clone = Event::where('slug', 'like', 'with-images-copy-%')->sole();
        [$copy] = $clone->racepack_image_paths;
        $this->assertNotSame($source, $copy);
        $disk->assertExists([$source, $copy]);

        $this->delete(route('admin.events.destroy', $event))->assertRedirect(route('admin.dashboard'));
        $disk->assertMissing($source);
        $disk->assertExists($copy);
    }

    public function test_only_admins_can_access_mailing_and_manual_ids_must_belong_to_the_event(): void
    {
        $event = $this->event();
        $other = $this->event('other', 'draft');
        $foreign = $this->registration($other->categories()->firstOrFail());
        $index = route('admin.events.racepack.index', $event);
        $preview = route('admin.events.racepack.preview', $event);
        $send = route('admin.events.racepack.send', $event);

        $this->get($index)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'finance']));
        $this->get($index)->assertForbidden();
        $this->post($preview, ['mode' => 'all'])->assertForbidden();
        $this->post($send)->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->from($index)->post($preview, ['mode' => 'manual', 'selection' => '[]'])
            ->assertSessionHasErrors('registration_ids');
        $this->from($index)->post($preview, ['mode' => 'manual', 'selection' => json_encode([$foreign->id])])
            ->assertSessionHasErrors('mailing');
        $this->assertDatabaseEmpty('jobs');
    }

    public function test_all_includes_every_status_and_confirmation_queues_each_registration_once(): void
    {
        $event = $this->event();
        $category = $event->categories()->firstOrFail();
        $email = 'shared@example.test';
        foreach (['pending_payment', 'awaiting_verification', 'verified', 'rejected'] as $status) {
            $this->registration($category, ['status' => $status, 'participant_email' => $email]);
        }

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $token = $this->preview($event, ['mode' => 'all'], 4);
        $this->assertDatabaseEmpty('jobs');

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post(route('admin.events.racepack.send', $event), ['token' => $token])->assertRedirect();
        }

        $this->assertDatabaseCount('race_pack_mailings', 1);
        $this->assertDatabaseCount('jobs', 4);
        $this->assertSame([$email, $email, $email, $email], RacePackMailRecipient::pluck('email')->all());

        $mailing = $event->racePackMailings()->sole();
        $this->get(route('admin.events.racepack.show', [$event, $mailing]))
            ->assertOk()->assertSee($email)->assertSee('Dalam antrean');
        $other = $this->event('private', 'draft');
        $this->get(route('admin.events.racepack.show', [$other, $mailing]))->assertNotFound();
    }

    public function test_verified_mode_sends_only_to_verified_registrations_for_the_event(): void
    {
        $event = $this->event();
        $category = $event->categories()->sole();
        $verified = $this->registration($category, ['status' => 'verified']);
        $pending = $this->registration($category, ['participant_name' => 'Peserta Menunggu']);
        $this->registration($category, ['status' => 'awaiting_verification']);
        $this->registration($category, ['status' => 'rejected']);
        $otherEvent = $this->event('other-event', 'draft');
        $this->registration($otherEvent->categories()->sole(), ['status' => 'verified']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('admin.events.racepack.index', [$event, 'status' => 'pending_payment']))
            ->assertOk()->assertSee('Peserta Menunggu')->assertSee('Peserta terverifikasi (1)');
        $preview = $this->post(route('admin.events.racepack.preview', $event), [
            'mode' => 'verified',
            'selection' => json_encode([$pending->id]),
        ])->assertOk()->assertSee('1 peserta terverifikasi');
        $this->post(route('admin.events.racepack.send', $event), ['token' => $preview->viewData('token')])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame($verified->id, RacePackMailRecipient::sole()->registration_id);
    }

    public function test_verified_mode_requires_a_new_preview_after_verification_status_changes(): void
    {
        $event = $this->event();
        $category = $event->categories()->sole();
        $previous = $this->registration($category, ['status' => 'verified']);
        $pending = $this->registration($category);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $token = $this->preview($event, ['mode' => 'verified'], 1);
        $previous->update(['status' => 'rejected']);
        $pending->update(['status' => 'verified']);
        $this->post(route('admin.events.racepack.send', $event), ['token' => $token])
            ->assertSessionHasErrors('mailing');

        $pending->update(['status' => 'pending_payment']);
        $this->from(route('admin.events.racepack.index', $event))
            ->post(route('admin.events.racepack.preview', $event), ['mode' => 'verified'])
            ->assertSessionHasErrors(['mailing' => 'Belum ada peserta terverifikasi untuk event ini.']);

        $this->assertDatabaseEmpty('race_pack_mailings');
        $this->assertDatabaseEmpty('jobs');
    }

    public function test_admin_can_filter_and_send_a_manual_selection_from_different_pages(): void
    {
        $event = $this->event();
        $category = $event->categories()->firstOrFail();
        $first = $this->registration($category, ['participant_name' => 'Peserta Awal']);
        for ($i = 0; $i < 19; $i++) {
            $this->registration($category);
        }
        $last = $this->registration($category, ['participant_name' => 'Peserta Akhir', 'status' => 'verified']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('admin.events.racepack.index', $event))->assertOk()
            ->assertSee('Peserta Awal')->assertDontSee('Peserta Akhir');
        $this->get(route('admin.events.racepack.index', [$event, 'page' => 2]))->assertOk()
            ->assertSee('Peserta Akhir')->assertDontSee('Peserta Awal');
        $this->get(route('admin.events.racepack.index', [$event, 'status' => 'verified', 'search' => $last->invoice_number]))
            ->assertOk()->assertSee('Peserta Akhir')->assertDontSee('Peserta Awal');

        $token = $this->preview($event, ['mode' => 'manual', 'selection' => json_encode([$first->id, (string) $last->id])], 2);
        $this->post(route('admin.events.racepack.send', $event), ['token' => $token])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('jobs', 2);
        $this->assertSame([$first->id, $last->id], RacePackMailRecipient::orderBy('id')->pluck('registration_id')->all());
    }

    public function test_confirmation_requires_a_new_preview_if_the_content_or_recipients_change(): void
    {
        $event = $this->event();
        $category = $event->categories()->firstOrFail();
        $registration = $this->registration($category);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $send = route('admin.events.racepack.send', $event);

        $token = $this->preview($event, ['mode' => 'all'], 1);
        $event->update(['racepack_information' => 'Lokasi baru']);
        $this->post($send, ['token' => $token])->assertSessionHasErrors('mailing');

        $token = $this->preview($event, ['mode' => 'all'], 1);
        $registration->update(['participant_email' => 'new@example.test']);
        $this->post($send, ['token' => $token])->assertSessionHasErrors('mailing');

        $token = $this->preview($event, ['mode' => 'all'], 1);
        $this->registration($category);
        $this->post($send, ['token' => $token])->assertSessionHasErrors('mailing');

        $this->assertDatabaseEmpty('race_pack_mailings');
        $this->assertDatabaseEmpty('jobs');
    }

    public function test_dispatch_failure_rolls_back_mailing_and_enqueued_jobs(): void
    {
        $event = $this->event();
        $category = $event->categories()->firstOrFail();
        $this->registration($category);
        $this->registration($category);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $token = $this->preview($event, ['mode' => 'all'], 2);
        $databaseQueue = Queue::connection('database');
        $throwAfterWrite = new class($databaseQueue)
        {
            public function __construct(private $queue) {}

            public function getDatabase()
            {
                return $this->queue->getDatabase();
            }

            public function push(SendRacePackAnnouncement $job): void
            {
                $this->queue->push($job);
                throw new RuntimeException('Queue insert failed.');
            }
        };
        Queue::shouldReceive('connection')->with('database')->andReturn($throwAfterWrite);

        $this->post(route('admin.events.racepack.send', $event), ['token' => $token])->assertServerError();

        $this->assertDatabaseEmpty('race_pack_mailings');
        $this->assertDatabaseEmpty('race_pack_mail_recipients');
        $this->assertDatabaseEmpty('jobs');
    }

    public function test_worker_sends_the_snapshotted_message_once_and_records_transport_failure(): void
    {
        $event = $this->event();
        $category = $event->categories()->firstOrFail();
        $first = $this->registration($category);
        $this->registration($category);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $token = $this->preview($event, ['mode' => 'all'], 2);
        $this->post(route('admin.events.racepack.send', $event), ['token' => $token])->assertSessionHasNoErrors();
        $event->update(['racepack_information' => 'Informasi pengganti']);
        $first->update(['participant_email' => 'updated@example.test']);

        [$sent, $failed] = RacePackMailRecipient::orderBy('id')->get()->all();
        $payload = json_decode(DB::table('jobs')->orderBy('id')->value('payload'), true);
        $job = unserialize($payload['data']['command']);
        $this->assertInstanceOf(SendRacePackAnnouncement::class, $job);
        $job->handle();
        $job->handle();

        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('Pengambilan Race Pack | Test Run', $message->getSubject());
        $this->assertSame($sent->email, $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('Bawa KTP.', $message->getHtmlBody());
        $this->assertStringNotContainsString('Informasi pengganti', $message->getHtmlBody());
        $this->assertSame('sent', $sent->fresh()->status);
        $this->assertNotNull($sent->fresh()->sent_at);

        Mail::shouldReceive('to')->once()->with($failed->email)->andReturnSelf();
        Mail::shouldReceive('send')->once()->withArgs(fn ($mail) => $mail instanceof RacePackAnnouncementMail)
            ->andThrow(new RuntimeException('Transport unavailable.'));
        try {
            (new SendRacePackAnnouncement($failed->id))->handle();
            $this->fail('Expected mail transport to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Transport unavailable.', $exception->getMessage());
        }
        $this->assertSame('failed', $failed->fresh()->status);
        $this->assertNull($failed->fresh()->sent_at);
    }

    private function preview(Event $event, array $input, int $count): string
    {
        return $this->post(route('admin.events.racepack.preview', $event), $input)
            ->assertOk()->assertViewHas('draft', fn (array $draft) => $draft['count'] === $count)
            ->viewData('token');
    }

    private function event(string $slug = 'test-run', string $status = 'published'): Event
    {
        $event = Event::create([
            'name' => 'Test Run',
            'slug' => $slug,
            'location' => 'Jakarta',
            'event_date' => now()->addMonth(),
            'registration_opens_at' => now()->subDay(),
            'registration_closes_at' => now()->addWeek(),
            'status' => $status,
            'racepack_information' => 'Bawa KTP.',
        ]);
        $event->categories()->create(['name' => '5K', 'quota' => 100, 'base_price' => 100000]);

        return $event;
    }

    private function registration(RaceCategory $category, array $overrides = []): Registration
    {
        return $category->registrations()->create(array_merge([
            'participant_name' => 'Peserta',
            'participant_email' => fake()->unique()->safeEmail(),
            'participant_phone' => '0811',
            'birth_date' => '1990-01-01',
            'gender' => 'male',
            'blood_type' => 'O',
            'emergency_contact_name' => 'Kontak',
            'emergency_contact_phone' => '0822',
            'invoice_number' => 'INV-'.str()->random(12),
            'amount' => 100000,
            'status' => 'pending_payment',
        ], $overrides));
    }
}
