<?php

namespace App\Policies;

use App\Actions\Weddings\ResolveWeddingMembership;
use App\Models\User;
use App\Models\VendorObligationResolution;
use App\Models\Wedding;

/**
 * Access boundary for durable obligation evidence.
 *
 * Default deny: only the Wedding owner may read. Members receive no automatic
 * access, and there is no public endpoint. A separately authorized technical
 * operator mechanism does not exist in this application, so operator access
 * stays closed until an access proposal is approved.
 */
class VendorObligationResolutionPolicy
{
    public function __construct(private ResolveWeddingMembership $membership) {}

    public function viewAny(User $user, Wedding $wedding): bool
    {
        return $this->isOwner($user, (int) $wedding->id);
    }

    public function view(User $user, VendorObligationResolution $resolution): bool
    {
        return $this->isOwner($user, (int) $resolution->wedding_id_snapshot);
    }

    private function isOwner(User $user, int $weddingId): bool
    {
        if (! $user->isEligibleForWeddingInvitation()) {
            return false;
        }

        $wedding = Wedding::withTrashed()->find($weddingId);
        if ($wedding === null) {
            return false;
        }

        return $this->membership->handle($user, $wedding)?->role === 'owner';
    }
}
