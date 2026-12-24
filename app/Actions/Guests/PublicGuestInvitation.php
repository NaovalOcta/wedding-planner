<?php

namespace App\Actions\Guests;

use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublicGuestInvitation
{
    public function __construct(private LockGuestWedding $lock, private GuestRsvpEligibility $eligibility) {}

    public function resolve(#[\SensitiveParameter] string $token): Wedding
    {
        if (! preg_match('/^[A-Za-z0-9_-]{43}$/D', $token)) {
            throw ValidationException::withMessages(['invitation' => 'Invitation is unavailable.']);
        }

        return Wedding::query()->where('guest_invitation_token_hash', hash('sha256', $token))->firstOrFail();
    }

    /** @return array<string, mixed> */
    public function handle(Wedding $parent, #[\SensitiveParameter] string $token): array
    {
        return DB::transaction(function () use ($parent, $token): array {
            $wedding = $this->lock->handle($parent);
            $now = now('UTC');
            $this->eligibility->invitation($wedding, $token, $now);
            $open = true;
            try {
                $this->eligibility->ordinary($wedding, $now);
            } catch (ValidationException) {
                $open = false;
            }

            return ['state' => $open ? 'open' : 'view_only', 'wedding' => [
                'title' => $wedding->wedding_name, 'start_date' => $wedding->wedding_date?->format('Y-m-d'),
                'end_date' => $wedding->wedding_end_date?->format('Y-m-d'), 'venue' => filled($wedding->venue) ? $wedding->venue : null,
                'venue_address' => filled($wedding->address) ? $wedding->address : null, 'city' => filled($wedding->city) ? $wedding->city : null,
            ], 'timezone' => 'Asia/Jakarta', 'server_now' => $now->toIso8601String(),
                'rsvp_cutoff_at' => $this->eligibility->rsvpCutoff($wedding)->toIso8601String(),
                'deadline_date' => $this->eligibility->rsvpCutoff($wedding)->setTimezone('Asia/Jakarta')->subDay()->format('Y-m-d'),
                'invitation_expires_at' => $wedding->guest_invitation_expires_at?->toIso8601String(),
                'max_pax_per_rsvp' => $wedding->rsvp_max_pax, 'can_submit' => $open, 'can_change' => false];
        }, 3);
    }
}
