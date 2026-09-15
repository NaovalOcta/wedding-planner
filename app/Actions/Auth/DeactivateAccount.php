<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeactivateAccount
{
    /**
     * Deactivate an active account without deleting its data.
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($account->account_status !== AccountStatus::Active) {
                throw ValidationException::withMessages([
                    'account' => __('This account is already deactivated.'),
                ]);
            }

            $account->forceFill([
                'account_status' => AccountStatus::Deactivated,
                'deactivated_at' => now(),
            ])->save();
        });
    }
}
