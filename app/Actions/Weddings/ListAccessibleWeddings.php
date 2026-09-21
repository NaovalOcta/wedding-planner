<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\WeddingMember;

class ListAccessibleWeddings
{
    /**
     * Get the authenticated user's Wedding memberships with an explicit, unified summary contract.
     *
     * @return array<int, array{membershipId: int, role: string, wedding: array{id: int, weddingName: string}}>
     */
    public function handle(User $user): array
    {
        return $user->weddingMemberships()
            ->with('wedding:id,wedding_name')
            ->orderBy('wedding_id')
            ->get()
            ->map(fn (WeddingMember $membership): array => [
                'membershipId' => $membership->id,
                'role' => $membership->role,
                'wedding' => [
                    'id' => $membership->wedding->id,
                    'weddingName' => $membership->wedding->wedding_name,
                ],
            ])
            ->all();
    }
}
