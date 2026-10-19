<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentReminderPreset as Preset;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class CalculateAppointmentReminder
{
    /** @return array{due_at: ?string, expired: bool, eligible: bool, warning: ?string} */
    public function handle(string $date, ?string $time, Preset $preset, bool $cancelled, CarbonImmutable $now): array
    {
        if (! $preset->supportsMode($time !== null)) {
            throw new InvalidArgumentException('Reminder preset is incompatible with the schedule.');
        }
        if ($preset === Preset::None) {
            return ['due_at' => null, 'expired' => false, 'eligible' => false, 'warning' => null];
        }
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta');
        $start = $time === null ? $day : CarbonImmutable::parse($date.' '.$time, 'Asia/Jakarta');
        $due = match ($preset) {
            Preset::OnDay0900 => $day->setTime(9, 0),
            Preset::DayBefore0900 => $day->subDay()->setTime(9, 0),
            Preset::TwoDaysBefore0900 => $day->subDays(2)->setTime(9, 0),
            Preset::WeekBefore0900 => $day->subDays(7)->setTime(9, 0),
            Preset::AtStart => $start,
            Preset::Minutes5Before => $start->subMinutes(5),
            Preset::Minutes10Before => $start->subMinutes(10),
            Preset::Minutes15Before => $start->subMinutes(15),
            Preset::Minutes30Before => $start->subMinutes(30),
            Preset::Hour1Before => $start->subHour(),
            Preset::Hours2Before => $start->subHours(2),
        };
        $expired = $due->lessThan($now);

        return ['due_at' => $due->toIso8601String(), 'expired' => $expired, 'eligible' => ! $expired && ! $cancelled, 'warning' => $expired ? 'reminder_expired' : null];
    }
}
