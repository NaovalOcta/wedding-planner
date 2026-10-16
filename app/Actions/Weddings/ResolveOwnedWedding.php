<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Collection;

class ResolveOwnedWedding
{
    /**
     * @return array{state: 'none'|'active'|'trashed'|'multiple', wedding: Wedding|null}
     */
    public function handle(User $user): array
    {
        $memberships = $user->weddingMemberships()
            ->where('role', 'owner')
            ->with(['wedding' => fn ($query) => $query->withTrashed()])
            ->limit(2)
            ->get();

        return $this->classify($memberships);
    }

    /**
     * @param  Collection<int, WeddingMember>  $memberships
     * @return array{state: 'none'|'active'|'trashed'|'multiple', wedding: Wedding|null}
     */
    public function classify(Collection $memberships): array
    {
        if ($memberships->count() > 1) {
            return ['state' => 'multiple', 'wedding' => null];
        }

        if ($memberships->isEmpty()) {
            return ['state' => 'none', 'wedding' => null];
        }

        $wedding = $memberships->sole()->wedding;

        if ($wedding === null) {
            return ['state' => 'multiple', 'wedding' => null];
        }

        return ['state' => $wedding->trashed() ? 'trashed' : 'active', 'wedding' => $wedding];
    }
}
