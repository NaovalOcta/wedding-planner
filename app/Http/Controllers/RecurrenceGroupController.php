<?php

namespace App\Http\Controllers;

use App\Actions\Appointments\DeleteRecurrenceGroup;
use App\Actions\Appointments\ListAppointmentCards;
use App\Concerns\HandlesAppointmentPersistence;
use App\Models\RecurrenceGroup;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RecurrenceGroupController extends Controller
{
    use HandlesAppointmentPersistence;

    public function show(Request $request, Wedding $wedding, RecurrenceGroup $recurrenceGroup, ListAppointmentCards $list): Response
    {
        return Inertia::render('appointments/group-show', ['weddingId' => $wedding->id, 'group' => $list->detail($request->user(), $wedding, $recurrenceGroup)]);
    }

    public function destroy(Request $request, Wedding $wedding, RecurrenceGroup $recurrenceGroup, DeleteRecurrenceGroup $delete): RedirectResponse
    {
        $this->persistAppointment(fn () => $delete->handle($request->user(), $recurrenceGroup));

        return to_route('weddings.appointments.index', $wedding);
    }
}
