<?php

namespace App\Actions\Guests;

use Symfony\Component\HttpKernel\Exception\HttpException;

class UnavailableGuestOtpTransport implements GuestOtpTransport
{
    public function assertAvailable(): void
    {
        throw new HttpException(503, 'Phone verification is unavailable.');
    }

    public function send(string $challengeId, #[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $code): string
    {
        $this->assertAvailable();

        throw new \LogicException('Unreachable: the unavailable transport always refuses to send.');
    }
}
