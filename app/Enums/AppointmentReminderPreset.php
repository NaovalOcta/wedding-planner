<?php

namespace App\Enums;

enum AppointmentReminderPreset: string
{
    case None = 'none';
    case OnDay0900 = 'on_day_0900';
    case AtStart = 'at_start';
    case Minutes5Before = 'minutes_5_before';
    case Minutes10Before = 'minutes_10_before';
    case Minutes15Before = 'minutes_15_before';
    case Minutes30Before = 'minutes_30_before';
    case Hour1Before = 'hour_1_before';
    case Hours2Before = 'hours_2_before';
    case DayBefore0900 = 'day_before_0900';
    case TwoDaysBefore0900 = 'two_days_before_0900';
    case WeekBefore0900 = 'week_before_0900';

    public function supportsMode(bool $timed): bool
    {
        return $timed ? $this !== self::OnDay0900 : in_array($this, [self::None, self::OnDay0900, self::DayBefore0900, self::TwoDaysBefore0900, self::WeekBefore0900], true);
    }
}
