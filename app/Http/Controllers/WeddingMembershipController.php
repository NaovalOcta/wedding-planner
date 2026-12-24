<?php

namespace App\Http\Controllers;

use App\Actions\Weddings\LeaveWedding;
use App\Http\Requests\Weddings\LeaveWeddingRequest;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class WeddingMembershipController extends Controller
{
    /**
     * Remove the authenticated member's access to the target Wedding.
     */
    public function destroy(LeaveWeddingRequest $request, Wedding $wedding, LeaveWedding $leaveWedding): RedirectResponse
    {
        Gate::authorize('leave', $wedding);

        $leaveWedding->handle($request->user(), $wedding, (string) $request->string('expected_cycle'));

        return to_route('dashboard');
    }
}
