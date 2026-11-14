<?php

namespace App\Actions\Weddings;

use App\Models\Wedding;
use App\Models\WeddingInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeWeddingInvitation
{
    /**
     * Revoke a usable invitation belonging to the supplied Wedding.
     */
    public function handle(Wedding $wedding, WeddingInvitation $invitation, string $expectedCycle): void
    {
        DB::transaction(function () use ($wedding, $invitation, $expectedCycle): void {
            $locked = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            app(RequireCurrentWeddingCycle::class)->handle($locked, $expectedCycle);
            $lockedInvitation = WeddingInvitation::query()
                ->where('wedding_id', $locked->id)
                ->lockForUpdate()
                ->findOrFail($invitation->id);

            if (! $lockedInvitation->isUsable()) {
                throw ValidationException::withMessages([
                    'invitation' => __('This Wedding invitation can no longer be revoked.'),
                ]);
            }

            $lockedInvitation->update(['revoked_at' => now()]);
        });
    }
}
