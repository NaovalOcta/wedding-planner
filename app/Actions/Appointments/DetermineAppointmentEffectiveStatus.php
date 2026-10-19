<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentEffectiveStatus;
use Carbon\CarbonImmutable;

class DetermineAppointmentEffectiveStatus
{
    /** @param array{start: CarbonImmutable, end: CarbonImmutable} $period */
    public function handle(array $period, bool $cancelled, CarbonImmutable $now): AppointmentEffectiveStatus
    {
        if ($cancelled) {
            return AppointmentEffectiveStatus::Cancelled;
        }
        if ($now->lessThan($period['start'])) {
            return AppointmentEffectiveStatus::Upcoming;
        }

        return $now->lessThan($period['end']) ? AppointmentEffectiveStatus::Ongoing : AppointmentEffectiveStatus::Completed;
    }
}
