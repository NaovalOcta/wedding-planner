<?php

namespace App\Actions\Events;

use App\Models\User;
use App\Models\Wedding;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;

class AuthorizeEventWrite
{
    public function __construct(private ResolveEventMembership $membership) {}

    public function handle(User $user, Wedding $wedding): void
    {
        if ($wedding->trashed() || $wedding->onboarding_status !== 'completed'
            || ! in_array($wedding->status, ['Planning', 'In Progress', 'Completed'], true)
            || ! (new WeddingPolicy($this->membership))->update($user, $wedding)) {
            throw new AuthorizationException;
        }
    }
}
