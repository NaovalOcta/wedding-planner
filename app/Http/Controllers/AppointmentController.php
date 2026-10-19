<?php

namespace App\Http\Controllers;

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\DeleteAppointment;
use App\Actions\Appointments\ListAppointmentCards;
use App\Actions\Appointments\SerializeAppointmentData;
use App\Actions\Appointments\UpdateAppointment;
use App\Actions\WeddingVendors\ListWeddingVendors;
use App\Concerns\HandlesAppointmentPersistence;
use App\Http\Requests\Appointments\IndexAppointmentRequest;
use App\Http\Requests\Appointments\StoreAppointmentRequest;
use App\Http\Requests\Appointments\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    use HandlesAppointmentPersistence;

    public function index(IndexAppointmentRequest $request, Wedding $wedding, ListAppointmentCards $list, ListWeddingVendors $vendors): Response
    {
        $cards = $list->handle($request->user(), $wedding, $request->filters());

        return Inertia::render('appointments/index', ['weddingId' => $wedding->id, 'appointments' => ['data' => $cards->items(), 'links' => $cards->linkCollection()->all(),
            'meta' => ['current_page' => $cards->currentPage(), 'last_page' => $cards->lastPage(), 'per_page' => $cards->perPage(), 'total' => $cards->total(), 'from' => $cards->firstItem(), 'to' => $cards->lastItem()]],
            'filters' => $request->filters(), 'permissions' => ['create' => $request->user()->can('update', $wedding)],
            'vendorSelector' => Inertia::optional(function () use ($vendors, $request, $wedding): array {
                $result = $vendors->selector($request->user(), $wedding, $request->only(['vendor_q', 'vendor_page', 'vendor_per_page']));

                return ['data' => $result->getCollection()->map(fn (WeddingVendor $vendor): array => [
                    'id' => $vendor->id, 'vendor_name' => $vendor->vendor_name, 'budget_category' => ['id' => $vendor->budgetCategory->id, 'name' => $vendor->budgetCategory->name],
                    'booking_status' => $vendor->booking_status->value, 'priority' => $vendor->priority->value])->values()->all(),
                    'links' => $result->linkCollection()->all(), 'meta' => ['current_page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'per_page' => $result->perPage(), 'total' => $result->total(), 'from' => $result->firstItem(), 'to' => $result->lastItem()]];
            })]);
    }

    public function show(Request $request, Wedding $wedding, Appointment $appointment, ListAppointmentCards $list): Response
    {
        return Inertia::render('appointments/show', ['weddingId' => $wedding->id, 'appointment' => $list->detail($request->user(), $wedding, $appointment)]);
    }

    public function store(StoreAppointmentRequest $request, Wedding $wedding, CreateAppointment $create, SerializeAppointmentData $serialize): RedirectResponse
    {
        $appointments = $this->persistAppointment(fn () => $create->handle($request->user(), $wedding, $request->validated()));
        $now = CarbonImmutable::now();
        $metadata = $appointments->map(fn (Appointment $appointment): array => ['occurrence_id' => $appointment->id, ...$serialize->handle($appointment, $now)['reminder']])->values()->all();
        Inertia::flash('appointment_reminders', $metadata);
        $first = $appointments->firstOrFail();

        return $first->recurrence_group_id === null ? to_route('weddings.appointments.show', [$wedding, $first]) : to_route('weddings.recurrence-groups.show', [$wedding, $first->recurrence_group_id]);
    }

    public function update(UpdateAppointmentRequest $request, Wedding $wedding, Appointment $appointment, UpdateAppointment $update, SerializeAppointmentData $serialize): RedirectResponse
    {
        $appointment = $this->persistAppointment(fn () => $update->handle($request->user(), $appointment, $request->validated()));
        Inertia::flash('appointment_reminders', [['occurrence_id' => $appointment->id, ...$serialize->handle($appointment, CarbonImmutable::now())['reminder']]]);

        return to_route('weddings.appointments.show', [$wedding, $appointment]);
    }

    public function cancel(Request $request, Wedding $wedding, Appointment $appointment, CancelAppointment $cancel): RedirectResponse
    {
        $this->persistAppointment(fn () => $cancel->handle($request->user(), $appointment));

        return to_route('weddings.appointments.show', [$wedding, $appointment]);
    }

    public function destroy(Request $request, Wedding $wedding, Appointment $appointment, DeleteAppointment $delete): RedirectResponse
    {
        $this->persistAppointment(fn () => $delete->handle($request->user(), $appointment));

        return to_route('weddings.appointments.index',$wedding);
    }
}
