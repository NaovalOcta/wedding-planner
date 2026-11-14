<?php

namespace App\Http\Controllers;

use App\Actions\Weddings\RedeemWeddingInvitation;
use App\Http\Requests\Weddings\RedeemWeddingInvitationRequest;
use Illuminate\Http\RedirectResponse;

class RedeemWeddingInvitationController extends Controller
{
    /**
     * Redeem an invitation for the authenticated invitation target.
     */
    public function store(
        RedeemWeddingInvitationRequest $request,
        RedeemWeddingInvitation $redeemWeddingInvitation,
    ): RedirectResponse {
        $redeemWeddingInvitation->handle($request->user(), $request->invitationToken(), $request->string('expected_cycle')->toString());

        return to_route('dashboard');
    }
}
