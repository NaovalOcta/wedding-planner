<?php

namespace App\Actions\Guests;

use Symfony\Component\HttpKernel\Exception\HttpException;

class UnavailableGuestOtpTransport implements GuestOtpTransport
{
    public function assertAvailable(): void
    {
        throw new HttpException(503, 'Phone verification is unavailable.');
    }

    public function send(string $challengeId, #[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $code): void
    {
        $this->assertAvailable();
    }
}
