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

        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        $intended = $request->session()->pull('url.intended');

        if ($this->destination->acceptsIntended($request->user(), $request, $intended)) {
            return redirect()->to($intended);
        }

        $target = $this->destination->for($request->user(), $request);

        return redirect()->to($target.($request->routeIs('verification.verify') ? '?verified=1' : ''));
    }
}
