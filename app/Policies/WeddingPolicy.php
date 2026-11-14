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
        $membership = $this->resolveWeddingMembership->handle($user, $wedding);

        if ($membership === null) {
            return false;
        }

        if ($membership->role === 'owner') {
            return true;
        }

        return $membership->role === 'member' && $wedding->status !== 'Cancelled';
    }

    /**
     * Determine whether the user can cancel the wedding.
     */
    public function cancel(User $user, Wedding $wedding): bool
    {
        if ($wedding->status === 'Cancelled') {
            return false;
        }

        return $this->hasRole($user, $wedding, 'owner');
    }

    /**
     * Determine whether the user can restore the cancelled wedding.
     */
    public function restore(User $user, Wedding $wedding): bool
    {
        if ($wedding->status !== 'Cancelled') {
            return false;
        }

        return $this->hasRole($user, $wedding, 'owner');
    }

    /**
     * Determine whether the user can soft delete the wedding.
     */
    public function delete(User $user, Wedding $wedding): bool
    {
        if ($wedding->status !== 'Cancelled') {
            return false;
        }

        return $this->hasRole($user, $wedding, 'owner');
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
     * Determine whether the user may initiate a Wedding reset.
     */
    public function reset(User $user, Wedding $wedding): bool
    {
        return $user->isEligibleForWeddingInvitation()
            && ! $wedding->trashed()
            && $wedding->status !== 'Cancelled'
            && $this->hasRole($user, $wedding, 'owner');
    }

    private function hasRole(User $user, Wedding $wedding, string $role): bool
    {
        return $this->resolveWeddingMembership->handle($user, $wedding)?->role === $role;
    }
}
