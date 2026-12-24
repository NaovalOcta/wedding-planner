<?php

namespace App\Http\Middleware;

use App\Actions\Auth\TrackAuthSessionVersion;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fail closed when a session carries a stale authentication epoch.
 *
 * Runs after the session starts and the guard resolves, and before any
 * authorization-dependent controller. A legacy unstamped session may
 * initialize only while the authoritative epoch is still zero.
 */
class EnforceAuthSessionVersion
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $request->hasSession()) {
            return $next($request);
        }

        $userId = (int) $user->getAuthIdentifier();
        $authoritative = (int) User::query()->whereKey($userId)->value('auth_session_version');
        $proof = TrackAuthSessionVersion::read($request);

        if ($proof !== null && $proof['user_id'] === $userId && $proof['version'] === $authoritative) {
            return $next($request);
        }

        if ($proof === null && $authoritative === 0) {
            TrackAuthSessionVersion::put($request, $userId, 0);

            return $next($request);
        }

        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->guest(route('login.owner'));
    }
}
