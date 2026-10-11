<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeactivateAccount
{
    /**
     * Deactivate an active account without deleting its data.
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($account->password !== $user->password) {
                throw ValidationException::withMessages([
                    'account' => __('Account credentials changed. Please log in again before confirming deactivation.'),
                ]);
            }

            if ($account->account_status !== AccountStatus::Active) {
                throw ValidationException::withMessages([
                    'account' => __('This account is already deactivated.'),
                ]);
            }

            if (! $account->forceFill([
                'account_status' => AccountStatus::Deactivated,
                'deactivated_at' => now(),
            ])->save()) {
                throw new RuntimeException('Account deactivation could not be saved.');
            }
        });
    }
}
