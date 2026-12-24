<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateWeddingInvitation
{
    /**
     * Create an invitation and invalidate any current invitation for the same user and Wedding.
     *
     * @return array{invitation: WeddingInvitation, token: string}
     */
    public function handle(User $invitedBy, Wedding $wedding, string $email, string $expectedCycle): array
    {
        $targetUser = User::query()
            ->where('email', mb_strtolower(trim($email)))
            ->first(['id']);

        if ($targetUser === null) {
            throw $this->ineligibleEmail();
        }

        return DB::transaction(function () use ($invitedBy, $wedding, $targetUser, $expectedCycle): array {
            $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            app(RequireCurrentWeddingCycle::class)->handle($lockedWedding, $expectedCycle);

            $invitedUser = User::query()
                ->whereKey($targetUser->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $invitedUser->isEligibleForWeddingInvitation()) {
                throw $this->ineligibleEmail();
            }

            if (WeddingMember::query()
                ->where('user_id', $invitedUser->id)
                ->where('wedding_id', $wedding->id)
                ->exists()) {
                throw $this->ineligibleEmail();
            }

            WeddingInvitation::query()
                ->where('wedding_id', $wedding->id)
                ->where('invited_user_id', $invitedUser->id)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->update(['revoked_at' => now()]);

            $token = bin2hex(random_bytes(32));
            $invitation = WeddingInvitation::query()->create([
                'wedding_id' => $wedding->id,
                'invited_user_id' => $invitedUser->id,
                'invited_by_user_id' => $invitedBy->id,
                'code_hash' => hash('sha256', $token),
                'expires_at' => now()->addMinutes((int) config('wedding-membership.invitation_lifetime_minutes')),
            ]);

            return ['invitation' => $invitation, 'token' => $token];
        });
    }

    /**
     * Create the public validation error used for unavailable invitation targets.
     */
    private function ineligibleEmail(): ValidationException
    {
        return ValidationException::withMessages([
            'email' => __('This email address cannot receive a Wedding invitation.'),
        ]);
    }
}
