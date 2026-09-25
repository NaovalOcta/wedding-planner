<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Enums\AuthenticationEntry;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginViewResponse;

class LoginEntryController extends Controller
{
    public function owner(Request $request, AuthenticationEntryContext $context): LoginViewResponse
    {
        $context->select($request, AuthenticationEntry::Owner);

        return app(LoginViewResponse::class);
    }

    public function member(Request $request, AuthenticationEntryContext $context): LoginViewResponse
    {
        $context->select($request, AuthenticationEntry::Member);

        return app(LoginViewResponse::class);
    }
}
