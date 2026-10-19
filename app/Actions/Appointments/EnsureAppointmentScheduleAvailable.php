<?php

namespace App\Actions\Appointments;

use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class EnsureAppointmentScheduleAvailable
{
    public function __construct(private CalculateAppointmentPeriod $calculator) {}

    /** @param list<array{start: CarbonImmutable, end: CarbonImmutable}> $periods */
    public function handle(Wedding $wedding, array $periods, ?int $exceptAppointmentId = null): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Scheduling requires an enclosing Wedding transaction.');
        }
        $existing = $wedding->appointments()->where('is_cancelled', false)->when($exceptAppointmentId, fn ($query) => $query->where('id', '!=', $exceptAppointmentId))->orderBy('id')->lockForUpdate()->get();
        $checked = [];
        foreach ($existing as $appointment) {
            $checked[] = $this->calculator->handle($appointment->appointment_date->format('Y-m-d'), $appointment->start_time, $appointment->duration);
        }
        foreach ($periods as $candidate) {
            foreach ($checked as $period) {
                if ($candidate['start'] < $period['end'] && $period['start'] < $candidate['end']) {
                    throw ValidationException::withMessages(['appointment_date' => __('The Appointment schedule conflicts with another Appointment.')]);
                }
            }
            $checked[] = $candidate;
        }
    }
}
