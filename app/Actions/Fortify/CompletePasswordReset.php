<?php

namespace App\Actions\Fortify;

use App\Actions\Auth\RevokeAccountSessions;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\CompletePasswordReset as FortifyCompletePasswordReset;
use RuntimeException;

class CompletePasswordReset extends FortifyCompletePasswordReset
{
    public function __construct(private RevokeAccountSessions $revokeAccountSessions) {}

    /** @param User $user */
    public function __invoke(StatefulGuard $guard, $user): void
    {
        $user->setRememberToken(Str::random(60));

        if (! $user->save()) {
            throw new RuntimeException('Password reset could not be completed.');
        }

        $this->revokeAccountSessions->handle($user);
        $user->getConnection()->afterCommit(static fn () => event(new PasswordReset($user)));
    }
}
