<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Selective session revocation for successful Google Account Linking changes.
 *
 * Unlike the all-session revocation used by credential changes, this keeps the
 * initiating session, increments the monotonic authentication epoch once,
 * rotates the remember token and removes every other database session.
 */
class RevokeOtherAccountSessions
{
    public const MAX_VERSION = 4294967295;

    public function handle(User $user, string $currentSessionId): int
    {
        $connection = $user->getConnection();

        if ($connection->transactionLevel() === 0
            || config('session.driver') !== 'database'
            || DB::connection(config('session.connection')) !== $connection) {
            throw new RuntimeException('Transactional Google account session revocation is unavailable.');
        }

        if ($currentSessionId === '') {
            throw new RuntimeException('The initiating session could not be identified.');
        }

        $current = (int) $user->auth_session_version;

        if ($current >= self::MAX_VERSION) {
            throw new RuntimeException('The authentication session version is exhausted.');
        }

        $next = $current + 1;

        if (! $user->forceFill([
            'auth_session_version' => $next,
            'remember_token' => Str::random(60),
        ])->save()) {
            throw new RuntimeException('The authentication session version could not be saved.');
        }

        $connection->table(config('session.table'))
            ->where('user_id', $user->id)
            ->where('id', '!=', $currentSessionId)
            ->delete();

        return $next;
    }
}
