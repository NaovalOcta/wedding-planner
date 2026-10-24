<?php

namespace App\Actions\Guests;

use App\Models\User;
use App\Models\Wedding;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;

class AuthorizeGuestOwner
{
    private WeddingPolicy $policy;

    public function __construct(ResolveGuestMembership $membership)
    {
        $this->policy = new WeddingPolicy($membership);
    }

    public function handle(User $user, Wedding $wedding): void
    {
        if (! $this->policy->update($user, $wedding)) {
            throw new AuthorizationException;
        }
    }
}
