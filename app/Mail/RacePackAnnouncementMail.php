<?php

namespace App\Mail;

use App\Services\RacePackDescription;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RacePackAnnouncementMail extends Mailable
{
    public function __construct(
        private string $announcementSubject,
        private string $announcementBody,
        private bool $bodyIsHtml = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->announcementSubject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.race-pack-announcement', with: [
            'announcementHtml' => app(RacePackDescription::class)->render($this->announcementBody, $this->bodyIsHtml),
        ]);
    }
}
