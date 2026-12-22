<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

/**
 * Re-establish the initiating session after a committed GAL mutation.
 *
 * The authenticated principal is preserved without another authentication
 * event; only the session identifier, CSRF token and epoch stamp are refreshed.
 */
class RefreshAuthenticatedSession
{
    public function handle(Request $request, User $user, int $version): void
    {
        $guard = Auth::guard('web');
        $guard->setUser($user);

        $request->session()->regenerate();
        $request->session()->regenerateToken();
        TrackAuthSessionVersion::put($request, $user->id, $version);

        Cookie::queue(Cookie::forget($guard->getRecallerName()));
    }
}
