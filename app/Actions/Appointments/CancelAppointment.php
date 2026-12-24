<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CancelAppointment
{
    public function __construct(private DeleteEmptyRecurrenceGroups $groups, private AuthorizeAppointmentWrite $authorizeWrite) {}

    public function handle(User $user, Appointment $appointment): Appointment
    {
        $persisted = Appointment::query()->findOrFail($appointment->id);

        return DB::transaction(function () use ($user, $persisted): Appointment {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            $this->authorizeWrite->handle($user, $wedding);
            $appointment = $wedding->appointments()->lockForUpdate()->findOrFail($persisted->id);
            if ($appointment->recurrence_group_id !== null) {
                $this->groups->validate($wedding, [$appointment->recurrence_group_id]);
            } elseif ($appointment->recurrence_sequence !== null) {
                throw ValidationException::withMessages(['appointment' => __('Recurrence ownership integrity could not be verified.')]);
            }
            $appointment->is_cancelled = true;
            if (! $appointment->save()) {
                throw new RuntimeException('Appointment cancellation could not be saved.');
            }

            return $appointment->refresh();
        }, 3);
    }
}
