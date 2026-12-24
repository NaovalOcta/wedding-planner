<?php

namespace App\Mail;

use App\Models\WeddingInvitation;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class WeddingInvitationMail extends Mailable
{
    /**
     * Create a new message instance.
     */
    public function __construct(public WeddingInvitation $invitation, public string $token) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Wedding invitation: '.$this->invitation->wedding->wedding_name,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'mail.wedding-invitation',
        );
    }
}
