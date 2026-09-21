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
    public function handle(User $user, Wedding $wedding): void
    {
        DB::transaction(function () use ($user, $wedding): void {
            $membership = WeddingMember::query()
                ->where('user_id', $user->id)
                ->where('wedding_id', $wedding->id)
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
