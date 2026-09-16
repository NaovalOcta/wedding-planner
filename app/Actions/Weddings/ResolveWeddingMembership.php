<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

class ResolveWeddingMembership
{
    /**
     * Resolve the authenticated user's membership for a specific wedding.
     */
    public function handle(User $user, Wedding $wedding): ?WeddingMember
    {
        return WeddingMember::query()
            ->where('user_id', $user->id)
            ->where('wedding_id', $wedding->id)
            ->first();
    }
}
