<?php

namespace App\Http\Responses;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse as VerifyEmailResponseContract;
use Symfony\Component\HttpFoundation\Response;

class VerifyEmailResponse implements VerifyEmailResponseContract
{
    public function __construct(
        private AuthenticationEntryContext $context,
        private DetermineAuthenticatedDestination $destination,
    ) {}

    public function toResponse(mixed $request): Response
    {
        $this->context->promote($request, $request->user());
        $target = $this->destination->for($request->user());
        $intended = $request->session()->pull('url.intended');

        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        if ($target === route('dashboard') && in_array($intended, [route('dashboard'), route('dashboard', absolute: false)], true)) {
            return redirect()->to($target);
        }

        return redirect()->to($target.($request->routeIs('verification.verify') && $target === route('dashboard') ? '?verified=1' : ''));
    }
}
