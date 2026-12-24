<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ReactivateAccount
{
    /**
     * Reactivate a deactivated account during its configured window.
     */
    public function handle(User $user): User
    {
        return DB::transaction(function () use ($user): User {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $account->mayReactivate()) {
                throw ValidationException::withMessages([
                    'account' => __('This account can no longer be reactivated.'),
                ]);
            }

            if (! $account->forceFill([
                'account_status' => AccountStatus::Active,
                'deactivated_at' => null,
            ])->save()) {
                throw new RuntimeException('Account reactivation could not be saved.');
            }

            return $account;
        });
    }
}
