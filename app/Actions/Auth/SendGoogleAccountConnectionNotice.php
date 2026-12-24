<?php

namespace App\Actions\Auth;

use App\Mail\GoogleAccountConnectionChangedMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Throwable;

/**
 * Send one security notice after a committed Link/Unlink attempt.
 *
 * A transport failure never rolls back or repeats the committed mutation; it
 * produces a separate warning and a sanitized operational record instead.
 */
class SendGoogleAccountConnectionNotice
{
    public function handle(User $user, string $action): void
    {
        try {
            Mail::to($user->email)->send(new GoogleAccountConnectionChangedMail($action, now('Asia/Jakarta')));
        } catch (Throwable $exception) {
            Log::warning('Google account security notice could not be sent.', [
                'user_id' => $user->id,
                'action' => $action,
                'exception' => $exception::class,
            ]);
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => __('Your Google account setting changed, but the security notification could not be sent.'),
            ]);
        }
    }
}
