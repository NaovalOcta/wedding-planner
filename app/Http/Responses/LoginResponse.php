<?php

namespace App\Http\Responses;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use Illuminate\Support\Facades\Auth;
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
        if ($request->user()->hasPasswordCapability()) {
            $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($request->user()->getAuthPassword()));
        }

        $this->context->bindAndPromote($request, $request->user());

        return redirect()->to($this->destination->for($request->user(), $request));
    }
}
