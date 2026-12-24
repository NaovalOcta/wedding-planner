<?php

namespace App\Actions\Guests;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LockGuestWedding
{
    public function handle(Wedding $parent): Wedding
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Guest access requires a transaction.');
        }
        $membership = WeddingMember::query()->where('wedding_id', $parent->id)->where('role', 'owner')->first(['user_id']);
        if ($membership === null) {
            throw ValidationException::withMessages(['invitation' => 'Invitation is unavailable.']);
        }
        $owner = User::query()->whereKey($membership->user_id)->lockForUpdate()->firstOrFail();
        $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
        $owners = WeddingMember::query()->where('wedding_id', $wedding->id)->where('role', 'owner')->orderBy('id')->lockForUpdate()->get();
        if ($owners->count() !== 1 || $owners->first()->user_id !== $owner->id || $owner->account_status !== AccountStatus::Active) {
            throw ValidationException::withMessages(['invitation' => 'Invitation is unavailable.']);
        }

        return $wedding;
    }
}
