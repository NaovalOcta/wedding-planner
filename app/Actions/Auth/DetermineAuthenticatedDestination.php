<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\User;

class DetermineAuthenticatedDestination
{
    /**
     * Determine the route for an authenticated account state.
     */
    public function for(User $user): string
    {
        if ($user->account_status === AccountStatus::Deactivated) {
            return route('account.reactivate.show');
        }

        if (! $user->hasVerifiedEmail()) {
            return route('verification.notice');
        }

        return route('dashboard');
    }
}
