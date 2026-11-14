<?php

namespace App\Actions\Guests;

use Symfony\Component\HttpKernel\Exception\HttpException;

class FakeGuestOtpTransport implements GuestOtpTransport
{
    /** @var array<string, array{phone: string, code: string}> */
    private array $sent = [];

    public function assertAvailable(): void
    {
        if (! app()->environment('local', 'testing') || config('guest-rsvp.transport') !== 'fake') {
            throw new HttpException(503, 'Phone verification is unavailable.');
        }
    }

    public function send(string $challengeId, #[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $code): string
    {
        $this->assertAvailable();
        $this->sent[$challengeId] = ['phone' => $phone, 'code' => $code];

        return 'fake_accepted';
    }

    /** @return array{phone: string, code: string}|null */
    public function sent(string $challengeId): ?array
    {
        $this->assertAvailable();

        return $this->sent[$challengeId] ?? null;
    }
}
