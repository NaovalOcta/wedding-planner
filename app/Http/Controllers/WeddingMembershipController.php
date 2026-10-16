<?php

namespace App\Http\Controllers;

use App\Actions\Weddings\LeaveWedding;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WeddingMembershipController extends Controller
{
    /**
     * Remove the authenticated member's access to the target Wedding.
     */
    public function destroy(Request $request, Wedding $wedding, LeaveWedding $leaveWedding): RedirectResponse
    {
        Gate::authorize('leave', $wedding);

        $leaveWedding->handle($request->user(), $wedding);

        return to_route('dashboard');
    }
}
