<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailChangedNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $oldEmail,
        public string $newEmail,
        public bool $toNewAddress
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your email address was changed',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.email-change-notice',
            with: [
                'oldEmail' => $this->oldEmail,
                'newEmail' => $this->newEmail,
                'toNewAddress' => $this->toNewAddress,
            ],
        );
    }
}
