<?php

namespace App\Http\Responses;

use App\Actions\Auth\DetermineAuthenticatedDestination;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    /**
     * Create a login response.
     */
    public function __construct(private DetermineAuthenticatedDestination $destination) {}

    /**
     * Create the HTTP response for the authenticated account state.
     */
    public function toResponse($request)
    {
        return redirect()->to($this->destination->for($request->user()));
    }
}
