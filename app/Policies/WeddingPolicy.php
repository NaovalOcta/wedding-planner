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

    /**
     * Determine whether the user can update the wedding.
     */
    public function update(User $user, Wedding $wedding): bool
    {
        if ($wedding->status === 'Cancelled') {
            return false;
        }

        return $this->hasRole($user, $wedding, 'owner');
    }

    /**
     * Determine whether the user can invite a member to the Wedding.
     */
    public function inviteMember(User $user, Wedding $wedding): bool
    {
        return $this->hasRole($user, $wedding, 'owner');
    }

    /**
     * Determine whether the user can revoke an invitation for the Wedding.
     */
    public function revokeInvitation(User $user, Wedding $wedding): bool
    {
        return $this->hasRole($user, $wedding, 'owner');
    }

    /**
     * Determine whether the user can leave the Wedding as a member.
     */
    public function leave(User $user, Wedding $wedding): bool
    {
        return $this->hasRole($user, $wedding, 'member');
    }

    /**
     * Determine whether the user has the required contextual Wedding role.
     */
    private function hasRole(User $user, Wedding $wedding, string $role): bool
    {
        return $this->resolveWeddingMembership->handle($user, $wedding)?->role === $role;
    }
}
