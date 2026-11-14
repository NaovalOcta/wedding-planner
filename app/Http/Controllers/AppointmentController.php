<?php

namespace App\Http\Controllers;

use App\Actions\Appointments\BuildAppointmentManagementData;
use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\DeleteAppointment;
use App\Actions\Appointments\SerializeAppointmentData;
use App\Actions\Appointments\UpdateAppointment;
use App\Concerns\AppointmentQueryRules;
use App\Concerns\HandlesAppointmentPersistence;
use App\Concerns\LocksWeddingCycle;
use App\Http\Requests\Appointments\AppointmentWriteRequest;
use App\Http\Requests\Appointments\IndexAppointmentRequest;
use App\Http\Requests\Appointments\StoreAppointmentRequest;
use App\Http\Requests\Appointments\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    use AppointmentQueryRules;
    use HandlesAppointmentPersistence;
    use LocksWeddingCycle;

    public function index(IndexAppointmentRequest $request, Wedding $wedding, BuildAppointmentManagementData $management): Response
    {
        return Inertia::render('appointments/index', $management->handle($request->user(), $wedding, $request));
    }

    public function show(IndexAppointmentRequest $request, Wedding $wedding, Appointment $appointment, BuildAppointmentManagementData $management): Response
    {
        return Inertia::render('appointments/show', $management->handle($request->user(), $wedding, $request, $appointment));
    }

    public function store(StoreAppointmentRequest $request, Wedding $wedding, CreateAppointment $create, SerializeAppointmentData $serialize): RedirectResponse
    {
        $appointments = $this->persistAppointment(fn () => $this->writer($request, $wedding, fn (Wedding $locked) => $create->handle($request->user(), $locked, $request->validated())));
        $now = CarbonImmutable::now();
        $metadata = $appointments->map(fn (Appointment $appointment): array => ['occurrence_id' => (string) $appointment->getRawOriginal('id'), ...$serialize->handle($appointment, $now)['reminder']])->values()->all();
        Inertia::flash('appointment_reminders', $metadata);
        $first = $appointments->firstOrFail();

        return $first->recurrence_group_id === null ? to_route('weddings.appointments.show', ['wedding' => $wedding, 'appointment' => $first, ...$this->appointmentReturnQuery($request->query())]) : to_route('weddings.recurrence-groups.show', ['wedding' => $wedding, 'recurrenceGroup' => $first->recurrence_group_id, ...$this->appointmentReturnQuery($request->query())]);
    }

    public function update(UpdateAppointmentRequest $request, Wedding $wedding, Appointment $appointment, UpdateAppointment $update, SerializeAppointmentData $serialize): RedirectResponse
    {
        $appointment = $this->persistAppointment(fn () => $this->writer($request, $wedding, fn () => $update->handle($request->user(), $appointment, $request->validated())));
        Inertia::flash('appointment_reminders', [['occurrence_id' => (string) $appointment->getRawOriginal('id'), ...$serialize->handle($appointment, CarbonImmutable::now())['reminder']]]);

        return to_route('weddings.appointments.show', ['wedding' => $wedding, 'appointment' => $appointment, ...$this->appointmentReturnQuery($request->query())]);
    }

    public function cancel(AppointmentWriteRequest $request, Wedding $wedding, Appointment $appointment, CancelAppointment $cancel): RedirectResponse
    {
        $this->persistAppointment(fn () => $this->writer($request, $wedding, fn () => $cancel->handle($request->user(), $appointment)));

        return to_route('weddings.appointments.show', ['wedding' => $wedding, 'appointment' => $appointment, ...$this->appointmentReturnQuery($request->query())]);
    }

    public function destroy(AppointmentWriteRequest $request, Wedding $wedding, Appointment $appointment, DeleteAppointment $delete): RedirectResponse
    {
        $this->persistAppointment(fn () => $this->writer($request, $wedding, fn () => $delete->handle($request->user(), $appointment)));

        return to_route('weddings.appointments.index', ['wedding' => $wedding, ...$this->appointmentReturnQuery($request->query())]);
    }
}
