<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailChangeVerifyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $code,
        public string $newEmail,
        public int $ttlMinutes
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Verify your new email address',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.email-change-code',
            with: [
                'heading' => 'Verify your new email address',
                'intro' => "Enter the code below to finish moving your account to this email address. It expires in {$this->ttlMinutes} minutes. If you didn't request this, you can ignore this email.",
                'code' => $this->code,
            ],
        );
    }
}
