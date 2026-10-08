<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\SetLocalPasswordRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $props = [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];

        return Inertia::render('settings/security', $props);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        if (! $request->user()->update([
            'password' => $request->validated('password'),
        ])) {
            throw new RuntimeException('Password could not be saved.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }

    /**
     * Add the first local password for an eligible Google-authenticated user.
     */
    public function store(SetLocalPasswordRequest $request): RedirectResponse
    {
        if (! $request->user()->update([
            'password' => $request->validated('password'),
        ])) {
            throw new RuntimeException('Local password could not be saved.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Local password added.')]);

        return back();
    }
}
