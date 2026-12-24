<?php

namespace App\Actions\Weddings;

use App\Actions\Guests\ResolveGuestMembership;
use App\Models\User;
use App\Models\Wedding;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class AuthorizeWeddingReset
{
    public function __construct(private ResolveGuestMembership $membership) {}

    public function handle(User $actor, Wedding $parent): Wedding
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Reset authorization requires a transaction.');
        }

        $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
        $wedding = Wedding::query()->whereKey($parent->id)->lockForUpdate()->firstOrFail();
        if (! (new WeddingPolicy($this->membership))->reset($actor, $wedding)) {
            throw new AuthorizationException;
        }

        return $wedding;
    }
}
