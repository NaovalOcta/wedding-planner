<?php

namespace App\Http\Controllers\Auth;

use App\Http\Responses\VerifyEmailResponse;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController as FortifyEmailVerificationNotificationController;

class EmailVerificationNotificationController extends FortifyEmailVerificationNotificationController
{
    public function store(Request $request): Responsable
    {
        return $request->user()->hasVerifiedEmail()
            ? app(VerifyEmailResponse::class)
            : parent::store($request);
    }
}
