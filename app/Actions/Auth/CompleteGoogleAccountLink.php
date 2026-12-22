<?php

namespace App\Actions\Auth;

use App\Actions\Weddings\ResolveNavigationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Complete one state-bound Google Account Linking callback.
 *
 * The matching pending operation is consumed before provider exchange and the
 * user, credential, epoch and expiry are revalidated both before and after the
 * network call. Link never falls back to login or registration.
 */
class CompleteGoogleAccountLink
{
    public function __construct(
        private PendingGoogleAccountLink $pending,
        private LinkGoogleIdentity $linkGoogleIdentity,
        private RefreshAuthenticatedSession $refreshAuthenticatedSession,
        private SendGoogleAccountConnectionNotice $sendGoogleAccountConnectionNotice,
        private ResolveNavigationContext $resolveNavigationContext,
    ) {}

    public function handle(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            $this->pending->clear($request);

            return $this->failure($request, __('Google account connection could not be completed. Please sign in again.'));
        }

        if (! $this->pending->matchesCallback($request)) {
            return $this->failure($request, __('Google account connection could not be completed. Please try again.'));
        }

        $operation = $this->pending->consume($request);

        if ($request->filled('error')) {
            $request->session()->forget('state');

            return redirect()->route('security.edit', $this->returnQuery($request, $operation))
                ->with('status', __('Google account connection was cancelled.'));
        }

        try {
            $this->pending->validateCallback($request, $operation);

            $googleUser = Socialite::driver('google')->user();
            $identity = GoogleProviderIdentity::from($googleUser);

            $this->pending->validateCallback($request, $operation);

            $committed = $this->linkGoogleIdentity->handle(
                $user,
                $operation ?? [],
                $identity->subject,
                $identity->email,
                $request->session()->getId(),
            );
        } catch (ValidationException $exception) {
            $request->session()->forget('state');
            $errors = $exception->errors();

            if (! array_key_exists('google_link', $errors)) {
                $errors = ['google_link' => (string) (collect($errors)->flatten()->first()
                    ?? __('Google account connection could not be completed.'))];
            }

            return redirect()->route('security.edit', $this->returnQuery($request, $operation))
                ->withErrors($errors);
        } catch (Throwable $exception) {
            report($exception);
            $request->session()->forget('state');

            return $this->failure($request, __('Google account connection could not be completed. Please try again.'), $operation);
        }

        $refreshFailed = false;

        try {
            $this->refreshAuthenticatedSession->handle($request, $committed, (int) $committed->auth_session_version);
        } catch (Throwable $exception) {
            report($exception);
            $refreshFailed = true;
        }

        $this->sendGoogleAccountConnectionNotice->handle($committed, 'linked');

        if ($refreshFailed) {
            return redirect()->route('login.owner')
                ->with('status', __('Google account connected. Please sign in again.'));
        }

        return redirect()->route('security.edit', $this->returnQuery($request, $operation))
            ->with('status', __('Google account connected.'));
    }

    /**
     * Re-authorize only the matching operation's saved context for the current
     * actor. Callback query hints are never used as navigation authority.
     *
     * @param  array<string, mixed>|null  $operation
     * @return array{nav_origin?: string, nav_wedding?: string}
     */
    private function returnQuery(Request $request, ?array $operation): array
    {
        return $this->resolveNavigationContext->revalidateReturnQuery(
            $request->user(),
            $operation['return_context'] ?? null,
        );
    }

    /**
     * @param  array<string, mixed>|null  $operation
     */
    private function failure(Request $request, string $message, ?array $operation = null): RedirectResponse
    {
        return redirect()->route('security.edit', $this->returnQuery($request, $operation))
            ->withErrors(['google_link' => $message]);
    }
}
