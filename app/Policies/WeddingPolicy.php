<?php

namespace App\Policies;

use App\Actions\Weddings\ResolveWeddingMembership;
use App\Models\User;
use App\Models\Wedding;

class WeddingPolicy
{
    public function __construct(private ResolveWeddingMembership $resolveWeddingMembership) {}

    public function view(User $user, Wedding $wedding): bool
    {
        $membership = $this->resolveWeddingMembership->handle($user, $wedding);

        if ($membership === null) {
            return false;
        }

        if ($membership->role === 'owner') {
            return true;
        }

        return $membership->role === 'member' && $wedding->status !== 'Cancelled';
    }
}
