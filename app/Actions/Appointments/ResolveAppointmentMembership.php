<?php

namespace App\Actions\Appointments;

use App\Actions\Weddings\ResolveWeddingMembership;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use LogicException;

class ResolveAppointmentMembership extends ResolveWeddingMembership
{
    public function handle(User $user, Wedding $wedding): ?WeddingMember
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Current Appointment authority requires an enclosing Wedding transaction.');
        }

        return WeddingMember::query()->where('user_id', $user->id)->where('wedding_id', $wedding->id)->lockForUpdate()->first();
    }
}
