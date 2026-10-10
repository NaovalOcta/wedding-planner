<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\Passwords\DatabaseTokenRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use RuntimeException;

class RevokeAccountSessions
{
    public function handle(User $user, bool $invalidateResetTokens = false): void
    {
        $connection = $user->getConnection();

        if ($connection->transactionLevel() === 0
            || config('session.driver') !== 'database'
            || DB::connection(config('session.connection')) !== $connection) {
            throw new RuntimeException('Transactional account session revocation is unavailable.');
        }

        $broker = Password::broker(config('fortify.passwords'));
        $repository = $broker->getRepository();

        if (! $repository instanceof DatabaseTokenRepository || $repository->getConnection() !== $connection) {
            throw new RuntimeException('Transactional password recovery is unavailable.');
        }

        $connection->table(config('session.table'))->where('user_id', $user->id)->delete();

        if ($invalidateResetTokens) {
            $broker->deleteToken($user);
        }
    }
}
