<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\DetermineWeddingLifecycleStatus;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class GuestRsvpEligibility
{
    public function __construct(private DetermineWeddingLifecycleStatus $lifecycle) {}

    public function invitationCutoff(Wedding $wedding): CarbonImmutable
    {
        if ($wedding->wedding_end_date === null) {
            throw ValidationException::withMessages(['wedding' => 'Wedding dates are unavailable.']);
        }

        return CarbonImmutable::parse($wedding->wedding_end_date->format('Y-m-d'), 'Asia/Jakarta')->addDay()->startOfDay()->utc();
    }

    public function rsvpCutoff(Wedding $wedding): CarbonImmutable
    {
        if ($wedding->wedding_date === null || $wedding->rsvp_deadline_days_before < 1 || $wedding->rsvp_deadline_days_before > 365) {
            throw ValidationException::withMessages(['wedding' => 'Wedding RSVP settings are unavailable.']);
        }

        return CarbonImmutable::parse($wedding->wedding_date->format('Y-m-d'), 'Asia/Jakarta')
            ->subDays($wedding->rsvp_deadline_days_before)->addDay()->startOfDay()->utc();
    }

    public function viewEligible(Wedding $wedding): bool
    {
        return ! $wedding->trashed()
            && filled($wedding->wedding_name)
            && in_array($wedding->status, ['Planning', 'In Progress', 'Completed'], true)
            && $wedding->wedding_date !== null && $wedding->wedding_end_date !== null
            && $wedding->wedding_date->lte($wedding->wedding_end_date);
    }

    public function ordinary(Wedding $wedding, CarbonInterface $now): void
    {
        if (! $this->viewEligible($wedding)
            || $this->lifecycle->handle($wedding->wedding_date, $wedding->wedding_end_date, $now) !== 'Planning'
            || $now->gte($this->rsvpCutoff($wedding))) {
            throw ValidationException::withMessages(['wedding' => 'Ordinary RSVP is closed.']);
        }
    }

    public function invitation(Wedding $wedding, #[\SensitiveParameter] string $token, CarbonInterface $now): void
    {
        if (! $this->viewEligible($wedding)
            || $wedding->guest_invitation_invalidated_at !== null
            || $wedding->guest_invitation_expires_at === null
            || $now->gte($wedding->guest_invitation_expires_at)
            || $now->gte($this->invitationCutoff($wedding))
            || ! is_string($wedding->guest_invitation_token_hash)
            || ! preg_match('/^[A-Za-z0-9_-]{43}$/D', $token)
            || ! hash_equals($wedding->guest_invitation_token_hash, hash('sha256', $token))) {
            throw ValidationException::withMessages(['invitation' => 'Invitation is unavailable.']);
        }
    }
}
