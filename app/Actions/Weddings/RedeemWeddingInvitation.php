<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RedeemWeddingInvitation
{
    /**
     * Redeem an invitation for its authenticated target and create the membership atomically.
     */
    public function handle(User $user, string $token, string $expectedCycle): WeddingInvitation
    {
        return DB::transaction(function () use ($user, $token, $expectedCycle): WeddingInvitation {
            $resolvedInvitation = WeddingInvitation::query()
                ->where('code_hash', hash('sha256', $token))
                ->where('invited_user_id', $user->id)
                ->first();

            if ($resolvedInvitation === null) {
                throw $this->invalidInvitation();
            }

            $invitedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! $invitedUser->isEligibleForWeddingInvitation()) {
                throw $this->invalidInvitation();
            }

            $wedding = Wedding::query()->lockForUpdate()->findOrFail($resolvedInvitation->wedding_id);

            $invitation = WeddingInvitation::query()->where('wedding_id', $wedding->id)->lockForUpdate()->findOrFail($resolvedInvitation->id);

            if (! $invitation->isUsable()) {
                throw $this->invalidInvitation();
            }

            app(RequireCurrentWeddingCycle::class)->handle($wedding, $expectedCycle);

            if (WeddingMember::query()
                ->where('user_id', $invitedUser->id)
                ->where('wedding_id', $wedding->id)
                ->lockForUpdate()
                ->exists()) {
                throw $this->invalidInvitation();
            }

            WeddingMember::query()->create([
                'user_id' => $invitedUser->id,
                'wedding_id' => $wedding->id,
                'role' => 'member',
            ]);

            $invitation->update(['accepted_at' => now()]);

            return $invitation;
        });
    }

    /**
     * Create the public validation error for every unusable redemption attempt.
     */
    private function invalidInvitation(): ValidationException
    {
        return ValidationException::withMessages([
            'code' => __('This Wedding invitation is invalid or unavailable.'),
        ]);
    }
}
