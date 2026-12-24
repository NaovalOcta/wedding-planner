<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Weddings\ResolveNavigationContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'profile' => [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'email_verified_at' => $request->user()->email_verified_at,
                'phone_number' => $request->user()->phone_number,
                'profile_photo_url' => $request->user()->profilePhotoUrl(),
                'can_remove_profile_photo' => $request->user()->profile_photo !== null,
                'has_local_password' => $request->user()->hasPasswordCapability(),
            ],
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, ResolveNavigationContext $navigationContext): RedirectResponse
    {
        $user = $request->user();

        $user->fill($request->safe()->only(['name', 'email', 'phone_number']));

        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        if (! $user->save()) {
            throw new RuntimeException('Profile could not be saved.');
        }

        if ($emailChanged) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable) {
                report(new RuntimeException('Profile verification notification could not be dispatched.'));
                Inertia::flash('toast', [
                    'type' => 'warning',
                    'message' => __('Email updated but verification could not be sent. Please resend the verification email.'),
                ]);

                return to_route('profile.edit', $navigationContext->profileReturnQuery($request));
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit', $navigationContext->profileReturnQuery($request));
    }
}
