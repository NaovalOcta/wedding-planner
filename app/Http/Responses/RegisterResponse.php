<?php

namespace App\Http\Responses;

use App\Actions\Auth\AuthenticationEntryContext;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;

class RegisterResponse implements RegisterResponseContract
{
    public function __construct(private AuthenticationEntryContext $context) {}

    /**
     * Redirect newly registered users to the verification notice.
     */
    public function toResponse(mixed $request): RedirectResponse
    {
        $this->context->bindAndPromote($request, $request->user());

        return redirect()->route('verification.notice');
    }
}
