<?php

namespace App\Actions\Appointments;

use App\Actions\WeddingVendors\ResolveWeddingVendor;
use App\Concerns\AppointmentValidationRules;
use App\Models\Appointment;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UpdateAppointment
{
    use AppointmentValidationRules;

    public function __construct(private CalculateAppointmentPeriod $period, private EnsureAppointmentScheduleAvailable $available, private ResolveWeddingVendor $resolveVendor, private DeleteEmptyRecurrenceGroups $groups, private AuthorizeAppointmentWrite $authorizeWrite) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Appointment $appointment, array $data): Appointment
    {
        $persisted = Appointment::query()->findOrFail($appointment->id);

        return DB::transaction(function () use ($user, $persisted, $data): Appointment {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            $this->authorizeWrite->handle($user, $wedding);
            $appointment = $wedding->appointments()->lockForUpdate()->findOrFail($persisted->id);
            if ($appointment->recurrence_group_id !== null) {
                $this->groups->validate($wedding, [$appointment->recurrence_group_id]);
            } elseif ($appointment->recurrence_sequence !== null) {
                throw ValidationException::withMessages(['appointment' => __('Recurrence ownership integrity could not be verified.')]);
            }
            $data = $this->validateAppointmentInput($data, $appointment);
            $vendor = isset($data['wedding_vendor_id']) ? $this->resolveVendor->handle($user, $wedding, (int) $data['wedding_vendor_id']) : null;
            if (! $appointment->is_cancelled) {
                $this->available->handle($wedding, [$this->period->handle($data['appointment_date'], $data['start_time'], isset($data['duration']) ? (int) $data['duration'] : null)], $appointment->id);
            }
            $appointment->fill(Arr::only($data, $appointment->getFillable()));
            $appointment->weddingVendor()->associate($vendor);
            if (! $appointment->save()) {
                throw new RuntimeException('Appointment could not be saved.');
            }

            return $appointment->refresh();
        }, 3);
    }
}
