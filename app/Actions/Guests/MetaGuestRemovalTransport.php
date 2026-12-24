<?php

namespace App\Actions\Guests;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Development-compatible Meta WhatsApp transport for removal notifications.
 * Available only when the WhatsApp configuration is complete; simulates
 * nothing and claims nothing when it cannot send. Provider acceptance is
 * not delivery proof.
 */
class MetaGuestRemovalTransport extends GuestRemovalTransport
{
    public function available(): bool
    {
        $config = WhatsAppCloudApi::config();
        $template = config('services.whatsapp.removal_template');

        return $config !== null && is_string($template) && trim($template) !== '';
    }

    public function isSimulation(): bool
    {
        return false;
    }

    public function send(string $eventKey, string $phone, string $message): string
    {
        $template = config('services.whatsapp.removal_template');
        if (! $this->available() || ! is_string($template)) {
            throw new HttpException(503, 'Removal provider is not configured.');
        }

        return app(WhatsAppCloudApi::class)->sendTemplate(trim($template), $message, $phone);
    }
}
