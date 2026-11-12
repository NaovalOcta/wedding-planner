<?php

namespace App\Actions\Guests;

class GuestRemovalTransport
{
    public function available(): bool
    {
        return false;
    }

    public function isSimulation(): bool
    {
        return false;
    }

    public function send(string $eventKey, string $phone, string $message): string
    {
        throw new \LogicException('Removal provider is not configured.');
    }
}
