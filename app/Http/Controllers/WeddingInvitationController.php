<?php

namespace App\Http\Controllers;

use App\Actions\Weddings\CreateWeddingInvitation;
use App\Actions\Weddings\RevokeWeddingInvitation;
use App\Http\Requests\Weddings\StoreWeddingInvitationRequest;
use App\Mail\WeddingInvitationMail;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

class WeddingInvitationController extends Controller
{
    /**
     * Create a Wedding invitation and deliver its raw token after persistence commits.
     */
    public function store(
        StoreWeddingInvitationRequest $request,
        Wedding $wedding,
        CreateWeddingInvitation $createWeddingInvitation,
    ): RedirectResponse {
        Gate::authorize('inviteMember', $wedding);

        $credentials = $createWeddingInvitation->handle(
            $request->user(),
            $wedding,
            $request->invitationEmail(),
        );
        $invitation = $credentials['invitation']->load(['wedding', 'invitedUser']);

        Mail::to($invitation->invitedUser)->send(new WeddingInvitationMail($invitation, $credentials['token']));

        return to_route('dashboard');
    }

    /**
     * Revoke a pending Wedding invitation scoped to the target Wedding.
     */
    public function destroy(
        Wedding $wedding,
        WeddingInvitation $invitation,
        RevokeWeddingInvitation $revokeWeddingInvitation,
    ): RedirectResponse {
        Gate::authorize('revokeInvitation', $wedding);

        $revokeWeddingInvitation->handle($wedding, $invitation);

        return to_route('dashboard');
    }
}
