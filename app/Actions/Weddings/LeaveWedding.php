<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveWedding
{
    /**
     * Remove the authenticated user's member-level access to the target Wedding.
     */
    public function handle(User $user, Wedding $wedding, string $expectedCycle): void
    {
        DB::transaction(function () use ($user, $wedding, $expectedCycle): void {
            $locked = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            app(RequireCurrentWeddingCycle::class)->handle($locked, $expectedCycle);
            $membership = WeddingMember::query()
                ->where('user_id', $user->id)
                ->where('wedding_id', $locked->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($membership->role !== 'member') {
                throw ValidationException::withMessages([
                    'wedding' => __('Only a Wedding member may leave this Wedding.'),
                ]);
            }

            $membership->delete();
        });
    }
}
