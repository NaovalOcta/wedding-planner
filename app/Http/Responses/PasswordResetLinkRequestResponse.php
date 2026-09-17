<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Support\Responsable;

class PasswordResetLinkRequestResponse implements Responsable
{
    /**
     * Return the same feedback for all valid email submissions.
     */
    public function toResponse($request)
    {
        return back()->with('status', __('If an account can use password recovery, we sent a reset link.'));
    }
}
