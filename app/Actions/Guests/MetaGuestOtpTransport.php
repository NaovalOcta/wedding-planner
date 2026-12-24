<?php

namespace App\Actions\Guests;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Development-compatible Meta WhatsApp transport for verification codes.
 * Fails closed: unavailable configuration, unparsable responses and rejections
 * never pretend a code was accepted. Provider acceptance is not delivery proof.
 */
class MetaGuestOtpTransport implements GuestOtpTransport
{
    private const TEMPLATE_PURPOSE = 'otp_template';

    public function assertAvailable(): void
    {
        $this->template();
    }

    public function send(string $challengeId, #[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $code): string
    {
        $template = $this->template();

        return app(WhatsAppCloudApi::class)->sendTemplate($template, $code, $phone);
    }

    private function template(): string
    {
        $config = WhatsAppCloudApi::config();
        $template = config('services.whatsapp.'.self::TEMPLATE_PURPOSE);
        if ($config === null || ! is_string($template) || trim($template) === '') {
            throw new HttpException(503, 'Phone verification is unavailable.');
        }

        return trim($template);
    }
}
