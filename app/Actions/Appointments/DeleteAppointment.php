<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeleteAppointment
{
    public function __construct(private AuthorizeAppointmentWrite $authorizeWrite) {}

    public function handle(User $user, Appointment $appointment): void
    {
        $persisted = Appointment::query()->findOrFail($appointment->id);
        DB::transaction(function () use ($user, $persisted): void {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            $this->authorizeWrite->handle($user, $wedding);
            $appointment = $wedding->appointments()->lockForUpdate()->findOrFail($persisted->id);
            if ($appointment->recurrence_group_id !== null || $appointment->recurrence_sequence !== null) {
                throw ValidationException::withMessages(['appointment' => __('Appointment ini bagian dari recurrence group; gunakan operasi hapus seluruh grup.')]);
            }
            if (! $appointment->delete()) {
                throw new RuntimeException('Appointment could not be deleted.');
            }
        }, 3);
    }
}
