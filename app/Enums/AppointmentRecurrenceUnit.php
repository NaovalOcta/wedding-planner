<?php

namespace App\Enums;

enum AppointmentRecurrenceUnit: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
}
