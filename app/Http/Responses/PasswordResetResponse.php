<?php

namespace App\Http\Responses;

use Laravel\Fortify\Http\Responses\PasswordResetResponse as FortifyPasswordResetResponse;
use Symfony\Component\HttpFoundation\Response;

class PasswordResetResponse extends FortifyPasswordResetResponse
{
    public function toResponse(mixed $request): Response
    {
        $this->status = 'Password reset. Please log in again on all devices.';

        return parent::toResponse($request);
    }
}
