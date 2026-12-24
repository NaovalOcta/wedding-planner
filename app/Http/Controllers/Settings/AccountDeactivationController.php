<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\DeactivateAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\DeactivateAccountRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class AccountDeactivationController extends Controller
{
    public function store(DeactivateAccountRequest $request, DeactivateAccount $deactivateAccount): RedirectResponse
    {
        $deactivateAccount->handle($request->user());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', __('Your account has been deactivated.'));
    }
}
