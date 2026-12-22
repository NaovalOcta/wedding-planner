<?php

namespace App\Mail;

use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class GoogleAccountConnectionChangedMail extends Mailable
{
    public function __construct(
        public string $action,
        public CarbonInterface $occurredAt,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->action === 'linked'
                ? __('Google account connected')
                : __('Google account disconnected'),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'mail.google-account-connection-changed',
            with: [
                'action' => $this->action,
                'occurredAt' => $this->occurredAt,
            ],
        );
    }
}
