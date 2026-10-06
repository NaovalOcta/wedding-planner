<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Responses\VerifyEmailResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\VerifyEmailViewResponse;

class EmailVerificationPromptController extends Controller
{
    public function __invoke(Request $request): VerifyEmailViewResponse|VerifyEmailResponse
    {
        return $request->user()->hasVerifiedEmail()
            ? app(VerifyEmailResponse::class)
            : app(VerifyEmailViewResponse::class);
    }
}
