<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\Wedding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class GuestRsvpSession
{
    public function enter(Request $request, Wedding $wedding, #[\SensitiveParameter] string $invitation): void
    {
        $previous = $this->available($request);
        if (($previous['wedding_id'] ?? null) === $wedding->id && $previous['invitation'] === $invitation) {
            return;
        }
        $cycle = Wedding::query()->whereKey($wedding->id)->value('planning_cycle_version');
        $cycle = is_int($cycle) || is_string($cycle) ? (string) $cycle : '';
        if (! RequireCurrentWeddingCycle::isValid($cycle)) {
            throw new HttpException(503, 'Phone verification is unavailable.');
        }
        $this->put($request, ['wedding_id' => $wedding->id, 'invitation' => $invitation, 'planning_cycle' => $cycle, 'binding' => bin2hex(random_bytes(32))]);
    }

    /** @return array{wedding_id: int, invitation: string, planning_cycle: string, binding: string, challenge_id?: string, purpose?: string, proof?: string} */
    public function get(Request $request): array
    {
        return $this->available($request) ?? throw new HttpException(404, 'Invitation is unavailable.');
    }

    /** @return array{wedding_id: int, invitation: string, planning_cycle: string, binding: string, challenge_id?: string, purpose?: string, proof?: string}|null */
    public function available(Request $request): ?array
    {
        try {
            $encrypted = $request->session()->get('guest_rsvp');
            $context = is_string($encrypted) ? json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR) : null;
            if (is_array($context) && is_int($context['wedding_id'] ?? null) && is_string($context['invitation'] ?? null) && is_string($context['binding'] ?? null)) {
                $safe = ['wedding_id' => $context['wedding_id'], 'invitation' => $context['invitation'], 'binding' => $context['binding']];
                // Legacy authorities (pre-cutover sessions without a planning cycle) are no longer valid.
                if (! RequireCurrentWeddingCycle::isValid($context['planning_cycle'] ?? null)) {
                    $request->session()->forget('guest_rsvp');

                    return null;
                }
                $safe['planning_cycle'] = (string) $context['planning_cycle'];
                foreach (['challenge_id', 'purpose', 'proof'] as $key) {
                    if (is_string($context[$key] ?? null)) {
                        $safe[$key] = $context[$key];
                    }
                }

                return $safe;
            }
        } catch (Throwable) {
            $request->session()->forget('guest_rsvp');
        }

        return null;
    }

    /** @param array<string, mixed> $context */
    public function put(Request $request, #[\SensitiveParameter] array $context): void
    {
        $request->session()->put('guest_rsvp', Crypt::encryptString(json_encode($context, JSON_THROW_ON_ERROR)));
    }

    /** @return array{wedding_id: int, invitation: string, planning_cycle: string, binding: string, challenge_id: string, purpose: string, proof: string} */
    public function authority(Request $request, ?string $challengeId = null): array
    {
        $context = $this->get($request);
        if (! is_string($context['challenge_id'] ?? null) || ! is_string($context['purpose'] ?? null) || ! is_string($context['proof'] ?? null)) {
            throw new HttpException(403, 'Phone verification is required.');
        }
        if ($challengeId !== null && $context['challenge_id'] !== $challengeId) {
            throw new HttpException(409, 'The verification flow changed. Reload before trying again.');
        }

        return $context;
    }
}
