<?php

namespace App\Actions\Appointments;

use App\Actions\WeddingVendors\ResolveWeddingVendor;
use App\Concerns\AppointmentValidationRules;
use App\Enums\AppointmentRecurrenceUnit;
use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreateAppointment
{
    use AppointmentValidationRules;

    public function __construct(private CalculateAppointmentPeriod $period, private EnsureAppointmentScheduleAvailable $available, private ResolveWeddingVendor $resolveVendor, private GenerateAppointmentDates $dates, private AuthorizeAppointmentWrite $authorizeWrite) {}

    /** @param array<string, mixed> $data
     * @return Collection<int, Appointment>
     */
    public function handle(User $user, Wedding $wedding, array $data): Collection
    {
        return DB::transaction(function () use ($user, $wedding, $data): Collection {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            $this->authorizeWrite->handle($user, $wedding);
            $data = $this->validateAppointmentInput($data);
            $vendor = isset($data['wedding_vendor_id']) ? $this->resolveVendor->handle($user, $wedding, (int) $data['wedding_vendor_id']) : null;
            $dates = $data['recurrence_enabled'] ? $this->dates->handle($data['appointment_date'], (int) $data['recurrence_interval'], AppointmentRecurrenceUnit::from($data['recurrence_unit']), (int) $data['recurrence_count']) : [$data['appointment_date']];
            $periods = [];
            foreach ($dates as $date) {
                $periods[] = $this->period->handle($date, $data['start_time'], isset($data['duration']) ? (int) $data['duration'] : null);
            }
            $this->available->handle($wedding, $periods);
            $group = null;
            if ($data['recurrence_enabled']) {
                $group = new RecurrenceGroup;
                $group->wedding()->associate($wedding);
                $group->anchor_date = $data['appointment_date'];
                $group->recurrence_interval = $data['recurrence_interval'];
                $group->recurrence_unit = $data['recurrence_unit'];
                $group->recurrence_count = $data['recurrence_count'];
                if (! $group->save()) {
                    throw new RuntimeException('Recurrence group could not be saved.');
                }
            }
            $appointments = new Collection;
            foreach ($dates as $index => $date) {
                $appointment = new Appointment;
                $appointment->fill(Arr::only($data, $appointment->getFillable()));
                $appointment->appointment_date = $date;
                $appointment->wedding()->associate($wedding);
                $appointment->weddingVendor()->associate($vendor);
                $appointment->recurrenceGroup()->associate($group);
                $appointment->recurrence_sequence = $group === null ? null : $index + 1;
                if (! $appointment->save()) {
                    throw new RuntimeException('Appointment could not be saved.');
                }
                $appointments->push($appointment->refresh());
            }

            return $appointments;
        }, 3);
    }
}
