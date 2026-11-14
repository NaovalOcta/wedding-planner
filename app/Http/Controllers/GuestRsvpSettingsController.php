<?php

namespace App\Http\Controllers;

use App\Actions\Guests\UpdateGuestRsvpSettings;
use App\Http\Requests\Guests\UpdateGuestRsvpSettingsRequest;
use App\Models\Wedding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class GuestRsvpSettingsController extends Controller
{
    public function update(UpdateGuestRsvpSettingsRequest $request, Wedding $wedding, UpdateGuestRsvpSettings $update): JsonResponse|RedirectResponse
    {
        $update->handle($request->user(), $wedding, [
            'capacity' => $request->integer('capacity'),
            'max_pax_per_rsvp' => $request->integer('max_pax_per_rsvp'),
            'rsvp_deadline_days_before' => $request->integer('rsvp_deadline_days_before'),
            'expected_cycle' => $request->string('expected_cycle')->toString(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['state' => 'saved']);
        }

        $filters = [];
        if ($request->query('return_to') === 'guests') {
            $validator = validator($request->query(), [
                'search' => ['nullable', 'string', 'max:255'],
                'state' => ['nullable', 'in:active,hadir,tidak_hadir,without_rsvp,removed,pending'],
                'sort' => ['nullable', 'in:name,created_at,id'],
                'direction' => ['nullable', 'in:asc,desc'],
                'page' => ['integer', 'min:1'],
                'per_page' => ['integer', 'between:1,100'],
            ]);
            if (! $validator->fails()) {
                $filters = $validator->validated();
            }
        }

        return to_route('weddings.guests.index', ['wedding' => $wedding, ...$filters]);
    }
}
