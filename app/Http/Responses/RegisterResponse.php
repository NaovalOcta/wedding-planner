<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;

class RegisterResponse implements RegisterResponseContract
{
    /**
     * Redirect newly registered users to the verification notice.
     */
    public function toResponse($request)
    {
        return redirect()->route('verification.notice');
    }
}
