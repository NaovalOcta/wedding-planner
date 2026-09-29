<?php

namespace App\Http\Responses;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use App\Enums\AuthenticationEntry;
use Laravel\Fortify\Contracts\VerifyEmailResponse as VerifyEmailResponseContract;
use Laravel\Fortify\Http\Responses\VerifyEmailResponse as FortifyVerifyEmailResponse;

class VerifyEmailResponse implements VerifyEmailResponseContract
{
    public function __construct(private AuthenticationEntryContext $context, private DetermineAuthenticatedDestination $destination) {}

    public function toResponse($request)
    {
        $this->context->promote($request, $request->user());

        if (! $request->wantsJson()) {
            $entry = $this->context->peek($request, $request->user());
            $intended = $request->session()->get('url.intended');
            if ($this->destination->acceptsIntended($request->user(), $request, $intended)) {
                if ($entry === AuthenticationEntry::Owner) {
                    $this->context->consume($request, $request->user());
                }
            } else {
                $request->session()->forget('url.intended');
                if ($entry === AuthenticationEntry::Owner) {
                    return redirect()->to($this->destination->for($request->user(), $request).'?verified=1');
                }
            }
        }

        return (new FortifyVerifyEmailResponse)->toResponse($request);
    }
}
