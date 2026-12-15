<?php

namespace App\Jobs;

use App\Mail\RacePackAnnouncementMail;
use App\Models\RacePackMailRecipient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class SendRacePackAnnouncement implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public int $recipientId) {}

    public function handle(): void
    {
        $recipient = RacePackMailRecipient::with('mailing')->find($this->recipientId);
        if (! $recipient?->mailing) {
            return;
        }

        $claimed = RacePackMailRecipient::whereKey($this->recipientId)
            ->where('status', 'queued')
            ->update(['status' => 'sending']);
        if (! $claimed) {
            return;
        }

        try {
            $message = Mail::to($recipient->email)->send(new RacePackAnnouncementMail(
                $recipient->mailing->subject,
                $recipient->mailing->body,
                (bool) $recipient->mailing->body_is_html,
            ));
            if (! $message) {
                throw new RuntimeException('Race pack email was not accepted by the mailer.');
            }

            RacePackMailRecipient::whereKey($this->recipientId)->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $exception) {
            $this->failed();

            throw $exception;
        }
    }

    public function failed(): void
    {
        RacePackMailRecipient::whereKey($this->recipientId)
            ->whereIn('status', ['queued', 'sending'])
            ->update(['status' => 'failed']);
    }
}
