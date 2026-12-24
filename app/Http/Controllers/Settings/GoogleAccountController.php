<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\PendingGoogleAccountLink;
use App\Actions\Auth\RefreshAuthenticatedSession;
use App\Actions\Auth\SendGoogleAccountConnectionNotice;
use App\Actions\Auth\TrackAuthSessionVersion;
use App\Actions\Auth\UnlinkGoogleIdentity;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\GoogleAccountLinkRequest;
use App\Http\Requests\Settings\GoogleAccountUnlinkRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class GoogleAccountController extends Controller
{
    /**
     * Start a bound Google account Linking operation.
     */
    public function link(
        GoogleAccountLinkRequest $request,
        PendingGoogleAccountLink $pending,
        ResolveNavigationContext $resolveNavigationContext,
    ): SymfonyResponse {
        $user = $request->user();
        $returnContext = $resolveNavigationContext->securityReturnQuery($request);

        if ($user->authenticationIdentities()->where('provider', 'google')->exists()) {
            return to_route('security.edit', $resolveNavigationContext->revalidateReturnQuery($user, $returnContext))
                ->withErrors([
                    'google_link' => __('A Google account is already connected.'),
                ]);
        }

        try {
            $pending->begin($request, $user, $returnContext);
            $provider = Socialite::driver('google');

            if ($provider instanceof AbstractProvider) {
                $provider->with(['prompt' => 'select_account']);
            }

            $response = $provider->redirect();
            $pending->bindOAuthState($request);
        } catch (Throwable $exception) {
            $pending->clear($request);

            if ($exception instanceof ValidationException) {
                throw $exception;
            }

            report($exception);

            return to_route('security.edit', $resolveNavigationContext->revalidateReturnQuery($user, $returnContext))
                ->withErrors([
                    'google_link' => __('Google account connection could not be started.'),
                ]);
        }

        return Inertia::location($response);
    }

    /**
     * Unlink the authenticated user's own Google identity.
     */
    public function unlink(
        GoogleAccountUnlinkRequest $request,
        UnlinkGoogleIdentity $unlinkGoogleIdentity,
        RefreshAuthenticatedSession $refreshAuthenticatedSession,
        SendGoogleAccountConnectionNotice $sendGoogleAccountConnectionNotice,
        ResolveNavigationContext $resolveNavigationContext,
    ): RedirectResponse {
        $user = $request->user();
        $returnContext = $resolveNavigationContext->securityReturnQuery($request);
        $proof = TrackAuthSessionVersion::read($request);

        if ($proof === null) {
            return to_route('security.edit', $resolveNavigationContext->revalidateReturnQuery($user, $returnContext))
                ->withErrors([
                    'google_unlink' => __('Your session could not be verified. Please sign in again.'),
                ]);
        }

        try {
            $committed = $unlinkGoogleIdentity->handle(
                $user,
                (string) $request->validated('current_password'),
                $proof['version'],
                $request->session()->getId(),
            );
        } catch (ValidationException $exception) {
            return to_route('security.edit', $resolveNavigationContext->revalidateReturnQuery($user, $returnContext))
                ->withErrors($exception->errors());
        }

        $refreshFailed = false;

        try {
            $refreshAuthenticatedSession->handle($request, $committed, (int) $committed->auth_session_version);
        } catch (Throwable $exception) {
            report($exception);
            $refreshFailed = true;
        }

        $sendGoogleAccountConnectionNotice->handle($committed, 'unlinked');

        if ($refreshFailed) {
            return to_route('login.owner')->with('status', __('Google account disconnected. Please sign in again.'));
        }

        return to_route('security.edit', $resolveNavigationContext->revalidateReturnQuery($request->user(), $returnContext))
            ->with('status', __('Google account disconnected.'));
    }
}
