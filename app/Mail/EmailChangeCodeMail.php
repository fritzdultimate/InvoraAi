<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailChangeCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $code,
        public int $ttlMinutes
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Confirm your email change',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.email-change-code',
            with: [
                'heading' => 'Confirm your email change',
                'intro' => "We received a request to change the email address on your account. To confirm you own this address, enter the code below. It expires in {$this->ttlMinutes} minutes.",
                'code' => $this->code,
            ],
        );
    }
}
