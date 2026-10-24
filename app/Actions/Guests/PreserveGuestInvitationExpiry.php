<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\Wedding;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

class PreserveGuestInvitationExpiry
{
    public function __construct(private GuestRsvpEligibility $eligibility) {}

    /** The caller holds the current Wedding root before changing its dates. */
    public function handle(Wedding $wedding, CarbonInterface $now): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Invitation expiry maintenance requires the locked Wedding transaction.');
        }
        if (! array_key_exists('guest_invitation_token_hash', $wedding->getAttributes())) {
            return;
        }

        if ($wedding->wedding_date !== null) {
            $cutoff = app(GuestReconfirmationGrant::class)->cutoff($wedding);
            foreach (Guest::query()->where('wedding_id', $wedding->id)->where('requires_reconfirmation', true)->whereNotNull('reconfirmation_expires_at')->orderBy('id')->lockForUpdate()->get() as $guest) {
                $bound = $this->eligibility->viewEligible($wedding) ? $cutoff : $now->toImmutable();
                if ($bound->lt($guest->reconfirmation_expires_at)) {
                    $guest->reconfirmation_expires_at = $bound;
                    if (! $guest->save()) {
                        throw new \RuntimeException('Reconfirmation expiry could not be preserved.');
                    }
                }
            }
        }

        if ($wedding->guest_invitation_token_hash === null) {
            return;
        }

        $ceiling = $wedding->guest_invitation_expires_at;
        if (! $this->eligibility->viewEligible($wedding) || $ceiling === null) {
            $wedding->guest_invitation_invalidated_at ??= $now->toImmutable();
        } else {
            $currentEnd = $this->eligibility->invitationCutoff($wedding);
            if ($currentEnd->lt($ceiling)) {
                $wedding->guest_invitation_expires_at = $currentEnd;
                $ceiling = $currentEnd;
            }
            if ($now->gte($ceiling)) {
                $wedding->guest_invitation_invalidated_at ??= $now->toImmutable();
            }
        }
    }
}
