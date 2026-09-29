<?php

namespace App\Http\Responses;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    /**
     * Create a login response.
     */
    public function __construct(
        private DetermineAuthenticatedDestination $destination,
        private AuthenticationEntryContext $context,
    ) {}

    /**
     * Create the HTTP response for the authenticated account state.
     */
    public function toResponse($request)
    {
        $this->context->bindAndPromote($request, $request->user());

        return redirect()->to($this->destination->for($request->user(), $request));
    }
}
