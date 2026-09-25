<?php

namespace App\Http\Responses;

use App\Actions\Auth\AuthenticationEntryContext;
use Laravel\Fortify\Contracts\VerifyEmailResponse as VerifyEmailResponseContract;
use Laravel\Fortify\Http\Responses\VerifyEmailResponse as FortifyVerifyEmailResponse;

class VerifyEmailResponse implements VerifyEmailResponseContract
{
    public function __construct(private AuthenticationEntryContext $context) {}

    public function toResponse($request)
    {
        $this->context->promote($request, $request->user());

        return (new FortifyVerifyEmailResponse)->toResponse($request);
    }
}
