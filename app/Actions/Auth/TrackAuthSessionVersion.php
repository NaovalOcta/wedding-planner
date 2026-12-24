<?php

namespace App\Actions\Auth;

use Illuminate\Http\Request;

/**
 * Server-only authentication epoch stamp carried by verified sessions.
 *
 * The stamp records the User ID and auth_session_version that were current
 * when the credential proof succeeded. It is never exposed to the frontend.
 */
class TrackAuthSessionVersion
{
    public const SESSION_KEY = 'auth_session_version';

    public static function put(Request $request, int $userId, int $version): void
    {
        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $userId,
            'version' => $version,
        ]);
    }

    /**
     * @return array{user_id: int, version: int}|null
     */
    public static function read(Request $request): ?array
    {
        $proof = $request->session()->get(self::SESSION_KEY);

        if (! is_array($proof)
            || ! is_int($proof['user_id'] ?? null)
            || ! is_int($proof['version'] ?? null)) {
            return null;
        }

        return ['user_id' => $proof['user_id'], 'version' => $proof['version']];
    }
}
