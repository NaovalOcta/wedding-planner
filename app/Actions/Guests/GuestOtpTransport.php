<?php

namespace App\Actions\Guests;

use Symfony\Component\HttpKernel\Exception\HttpException;

interface GuestOtpTransport
{
    public function assertAvailable(): void;

    /**
     * Send the code and return the provider reference for this attempt.
     *
     * @throws HttpException Provider unavailable.
     * @throws ProviderRejectedException Provider refused the request.
     * @throws \RuntimeException Outcome could not be classified.
     */
    public function send(string $challengeId, #[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $code): string;
}
