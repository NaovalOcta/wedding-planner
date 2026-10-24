<?php

namespace App\Actions\Guests;

interface GuestOtpTransport
{
    public function assertAvailable(): void;

    public function send(string $challengeId, #[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $code): void;
}
