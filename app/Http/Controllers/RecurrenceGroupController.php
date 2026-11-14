<?php

namespace App\Http\Controllers;

use App\Actions\Appointments\BuildAppointmentManagementData;
use App\Actions\Appointments\DeleteRecurrenceGroup;
use App\Concerns\AppointmentQueryRules;
use App\Concerns\HandlesAppointmentPersistence;
use App\Concerns\LocksWeddingCycle;
use App\Http\Requests\Appointments\AppointmentWriteRequest;
use App\Http\Requests\Appointments\IndexAppointmentRequest;
use App\Models\RecurrenceGroup;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class RecurrenceGroupController extends Controller
{
    use AppointmentQueryRules;
    use HandlesAppointmentPersistence;
    use LocksWeddingCycle;

    public function show(IndexAppointmentRequest $request, Wedding $wedding, RecurrenceGroup $recurrenceGroup, BuildAppointmentManagementData $management): Response
    {
        return Inertia::render('appointments/group-show', $management->handle($request->user(), $wedding, $request, $recurrenceGroup));
    }

    public function destroy(AppointmentWriteRequest $request, Wedding $wedding, RecurrenceGroup $recurrenceGroup, DeleteRecurrenceGroup $delete): RedirectResponse
    {
        $this->persistAppointment(fn () => $this->writer($request, $wedding, fn () => $delete->handle($request->user(), $recurrenceGroup)));

        return to_route('weddings.appointments.index', ['wedding' => $wedding, ...$this->appointmentReturnQuery($request->query())]);
    }
}
