<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\ResolveWeddingMembership;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use LogicException;

class ResolveGuestMembership extends ResolveWeddingMembership
{
    public function handle(User $user, Wedding $wedding): ?WeddingMember
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Current Guest authority requires a Wedding transaction.');
        }

        return WeddingMember::query()->where('wedding_id', $wedding->id)->where('user_id', $user->id)->lockForUpdate()->first();
    }
}
