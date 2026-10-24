<?php

namespace App\Http\Middleware;

use App\Enums\AccountStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->account_status === AccountStatus::Active) {
            return $next($request);
        }

        if ($request->routeIs(
            'account.reactivate.*',
            'account.permanent-deletion.*',
            'auth.google.sensitive.*',
            'auth.google.callback',
            'logout',
            'guest-invitations.show',
            'guest-rsvp.*',
            'guest-phone-challenges.*',
        )) {
            return $next($request);
        }

        return redirect()->route('account.reactivate.show');
    }
}
