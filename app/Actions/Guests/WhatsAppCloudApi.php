<?php

namespace App\Actions\Guests;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Shared WhatsApp Cloud API template message client used by the Meta transports.
 * Fails closed: any missing or invalid configuration makes the client unavailable.
 * Provider response bodies are never propagated; errors are sanitized.
 */
class WhatsAppCloudApi
{
    /**
     * @return array{version: string, phone_number_id: string, access_token: string, language_code: string, timeout_seconds: int}|null
     */
    public static function config(): ?array
    {
        $version = config('services.whatsapp.version');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $accessToken = config('services.whatsapp.access_token');
        $languageCode = config('services.whatsapp.language_code');
        $timeoutSeconds = (int) config('services.whatsapp.timeout_seconds', 10);

        if (! is_string($version) || preg_match('/\Av\d+\.\d+\z/', $version) !== 1
            || ! is_string($phoneNumberId) || preg_match('/\A\d{1,32}\z/', $phoneNumberId) !== 1
            || ! is_string($accessToken) || trim($accessToken) === ''
            || ! is_string($languageCode) || preg_match('/\A[a-z]{2}(_[A-Z]{2})?\z/', $languageCode) !== 1
            || $timeoutSeconds < 1 || $timeoutSeconds > 30) {
            return null;
        }

        return ['version' => $version, 'phone_number_id' => $phoneNumberId, 'access_token' => trim($accessToken),
            'language_code' => $languageCode, 'timeout_seconds' => $timeoutSeconds];
    }

    /**
     * E.164-style normalized numbers enter as "+62..."; Meta expects digits without '+'.
     */
    public static function recipient(#[\SensitiveParameter] string $phone): string
    {
        $digits = preg_replace('/\A\+/', '', $phone);
        if (! preg_match('/\A[1-9]\d{6,14}\z/', (string) $digits)) {
            throw new RuntimeException('The recipient could not be normalized.');
        }

        return $digits;
    }

    /**
     * Send a template message with a single body parameter and return the provider message id.
     *
     * @throws ProviderRejectedException The provider refused the request (typically 4xx).
     * @throws RuntimeException The outcome could not be classified (timeout, 5xx, malformed response).
     */
    public function sendTemplate(string $templateName, #[\SensitiveParameter] string $bodyParameter, #[\SensitiveParameter] string $phone): string
    {
        $config = self::config();
        if ($config === null || trim($templateName) === ''
            || ! preg_match('/\A[a-z0-9_]{1,512}\z/', $templateName)) {
            throw new RuntimeException('The WhatsApp configuration is unavailable.');
        }

        try {
            $response = Http::baseUrl('https://graph.facebook.com')
                ->withToken($config['access_token'])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout($config['timeout_seconds'])
                ->post('/'.$config['version'].'/'.$config['phone_number_id'].'/messages', [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => self::recipient($phone),
                    'type' => 'template',
                    'template' => [
                        'name' => $templateName,
                        'language' => ['code' => $config['language_code']],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => [['type' => 'text', 'text' => $bodyParameter]],
                        ]],
                    ],
                ]);
        } catch (\Throwable) {
            // Network-level failure or timeout: the outcome is unknown to us.
            throw new RuntimeException('The provider delivery outcome could not be confirmed.');
        }

        if (! $response->successful()) {
            if ($response->clientError()) {
                throw new ProviderRejectedException;
            }

            throw new RuntimeException('The provider delivery outcome could not be confirmed.');
        }

        $messageId = $response->json('messages.0.id');
        if (! is_string($messageId) || ! preg_match('/\Awamid\.[A-Za-z0-9_-]+\z/', $messageId)) {
            throw new RuntimeException('The provider delivery outcome could not be confirmed.');
        }

        return $messageId;
    }
}
