<?php

namespace App\Listeners;

use App\Actions\Auth\TrackAuthSessionVersion;
use Illuminate\Auth\Events\Login;

/**
 * Stamp the epoch carried by the User snapshot that passed credential proof.
 *
 * Never reload the latest epoch here: doing so would let an in-flight login
 * validated before a GAL mutation be stamped as if it were fresh.
 */
class RecordAuthenticatedSessionVersion
{
    public function handle(Login $event): void
    {
        if (! request()->hasSession()) {
            return;
        }

        TrackAuthSessionVersion::put(
            request(),
            (int) $event->user->getAuthIdentifier(),
            (int) ($event->user->auth_session_version ?? 0),
        );
    }
}
