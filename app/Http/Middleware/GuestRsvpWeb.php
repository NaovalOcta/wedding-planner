<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GuestRsvpWeb
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('testing') && (config('database.default') !== 'mysql'
            || config('session.driver') !== 'database' || config('cache.default') !== 'database'
            || config('cache.stores.database.driver') !== 'database'
            || (config('session.connection') ?? config('database.default')) !== config('database.default')
            || (config('cache.stores.database.connection') ?? config('database.default')) !== config('database.default')
            || (config('cache.stores.database.lock_connection') ?? config('database.default')) !== config('database.default'))) {
            return $this->protect(response()->json(['message' => 'Guest session storage is unavailable.'], 503));
        }

        return $this->protect($next($request));
    }

    private function protect(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
