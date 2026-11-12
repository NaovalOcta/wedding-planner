<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class GuestReconfirmationGrant
{
    public function __construct(private GuestRsvpEligibility $eligibility) {}

    public function cutoff(Wedding $wedding): CarbonImmutable
    {
        if ($wedding->wedding_date === null) {
            $this->refuse();
        }

        return CarbonImmutable::parse($wedding->wedding_date->format('Y-m-d'), 'Asia/Jakarta')->startOfDay()->utc();
    }

    public function eligible(Wedding $wedding, CarbonInterface $now): void
    {
        if (! $this->eligibility->viewEligible($wedding) || ! in_array($wedding->status, ['Planning', 'In Progress'], true) || $now->gte($this->cutoff($wedding))) {
            $this->refuse();
        }
    }

    public function issue(Wedding $wedding, Guest $guest, CarbonInterface $now): void
    {
        $this->eligible($wedding, $now);
        $guest->reconfirmation_generation++;
        $guest->reconfirmation_issued_at = $now->toImmutable();
        $guest->reconfirmation_expires_at = $now->toImmutable()->addHours(24)->min($this->cutoff($wedding));
        $guest->reconfirmation_consumed_at = null;
    }

    public function validate(Wedding $wedding, Guest $guest, CarbonInterface $now): void
    {
        $this->eligible($wedding, $now);
        if ($guest->removed_at !== null || ! $guest->requires_reconfirmation || $guest->phone_verified_at === null || $guest->phone_normalized === null
            || $guest->reconfirmation_consumed_at !== null || $guest->reconfirmation_issued_at === null || $guest->reconfirmation_expires_at === null
            || $now->lt($guest->reconfirmation_issued_at) || $now->gte($guest->reconfirmation_expires_at)) {
            $this->refuse();
        }
    }

    private function refuse(): never
    {
        throw ValidationException::withMessages(['reconfirmation' => 'Reconfirmation authority is unavailable or expired.']);
    }
}
