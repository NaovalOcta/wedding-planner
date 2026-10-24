<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\DetermineWeddingLifecycleStatus;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LockGuestAdministration
{
    public function __construct(private AuthorizeGuestOwner $authorize, private DetermineWeddingLifecycleStatus $lifecycle) {}

    public function handle(User $actor, Wedding $parent): Wedding
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Administration requires a Wedding transaction.');
        }
        $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
        if (! $actor->isEligibleForWeddingInvitation()) {
            throw new AuthorizationException;
        }
        $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
        $this->authorize->handle($actor, $wedding);
        if (! in_array($wedding->status, ['Planning', 'In Progress'], true) || $wedding->wedding_date === null || $wedding->wedding_end_date === null
            || $this->lifecycle->handle($wedding->wedding_date, $wedding->wedding_end_date, now('UTC')) === 'Completed') {
            throw ValidationException::withMessages(['wedding' => 'Guest administration is unavailable for this lifecycle.']);
        }

        return $wedding;
    }
}
