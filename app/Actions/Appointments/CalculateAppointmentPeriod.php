<?php

namespace App\Actions\Appointments;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

class CalculateAppointmentPeriod
{
    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    public function handle(string $date, ?string $time, ?int $duration): array
    {
        $parsed = date_parse_from_format('Y-m-d', $date);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || $parsed['error_count'] || $parsed['warning_count'] || $parsed['year'] < 1000
            || ($time !== null && ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $time))
            || ($duration !== null && ($time === null || $duration < 1 || $duration > 1440))) {
            throw new InvalidArgumentException('Invalid Appointment period.');
        }
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta');
        $start = $time === null ? $day : CarbonImmutable::parse($date.' '.$time, 'Asia/Jakarta');

        return ['start' => $start, 'end' => $time === null || $duration === null ? $day->addDay() : $start->addMinutes($duration)];
    }
}
