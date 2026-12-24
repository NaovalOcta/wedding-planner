<?php

namespace App\Concerns;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Fence an HTTP Wedding-owned write behind the planning cycle guard.
 *
 * Locks the actor, rechecks eligibility, locks the root Wedding and validates
 * the caller's epoch before the mutation runs, so a stale request rolls back
 * without touching children. Any failure unwinds the whole operation.
 */
trait LocksWeddingCycle
{
    /**
     * @param  callable(Wedding): mixed  $operation
     */
    private function writer(Request $request, Wedding $parent, callable $operation): mixed
    {
        return DB::transaction(function () use ($request, $parent, $operation): mixed {
            $actor = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (! $actor->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            $membership = WeddingMember::query()->where('user_id', $actor->id)->where('wedding_id', $wedding->id)->lockForUpdate()->first();
            if ($membership === null) {
                throw new AuthorizationException;
            }
            app(RequireCurrentWeddingCycle::class)->handle($wedding, (string) $request->string('expected_cycle'));

            return $operation($wedding);
        }, 3);
    }
}
