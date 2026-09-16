<?php

namespace App\Policies;

use App\Actions\Weddings\ResolveWeddingMembership;
use App\Models\User;
use App\Models\Wedding;

class WeddingPolicy
{
    /**
     * Create a new policy instance.
     */
    public function __construct(private ResolveWeddingMembership $resolveWeddingMembership) {}

    /**
     * Determine whether the user can view the wedding.
     */
    public function view(User $user, Wedding $wedding): bool
    {
        return $this->resolveWeddingMembership->handle($user, $wedding) !== null;
    }
}
