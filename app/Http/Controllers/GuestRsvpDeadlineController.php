<?php

namespace App\Http\Controllers;

use App\Actions\Guests\UpdateGuestRsvpDeadline;
use App\Http\Requests\Guests\GuestRsvpDeadlineRequest;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;

class GuestRsvpDeadlineController extends Controller
{
    public function update(GuestRsvpDeadlineRequest $request, Wedding $wedding, UpdateGuestRsvpDeadline $update): RedirectResponse
    {
        $update->handle($request->user(), $wedding, $request->integer('rsvp_deadline_days_before'));

        return to_route('weddings.show', $wedding);
    }
}
