<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentRecurrenceUnit;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class GenerateAppointmentDates
{
    /** @return list<string> */
    public function handle(string $anchorDate, int $interval, AppointmentRecurrenceUnit $unit, int $count): array
    {
        if ($interval < 1 || $interval > 30 || $count < 2 || $count > 30) {
            throw new InvalidArgumentException('Invalid recurrence configuration.');
        }
        $anchor = CarbonImmutable::createFromFormat('!Y-m-d', $anchorDate, 'Asia/Jakarta');
        $dates = [];
        for ($sequence = 0; $sequence < $count; $sequence++) {
            $offset = $sequence * $interval;
            $dates[] = (match ($unit) {
                AppointmentRecurrenceUnit::Day => $anchor->addDays($offset),
                AppointmentRecurrenceUnit::Week => $anchor->addWeeks($offset),
                AppointmentRecurrenceUnit::Month => $anchor->addMonthsNoOverflow($offset),
            })->format('Y-m-d');
        }

        return $dates;
    }
}
