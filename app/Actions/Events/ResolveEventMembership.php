<?php

namespace App\Actions\Events;

use App\Actions\Weddings\ResolveWeddingMembership;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;

class ResolveEventMembership extends ResolveWeddingMembership
{
    public function handle(User $user, Wedding $wedding): ?WeddingMember
    {
        return WeddingMember::query()->where('user_id', $user->id)->where('wedding_id', $wedding->id)
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->first();
    }
}
