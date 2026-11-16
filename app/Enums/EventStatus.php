<?php

namespace App\Enums;

enum EventStatus: string
{
    case Draft = 'Draft';
    case Scheduled = 'Scheduled';
    case Completed = 'Completed';
    case Cancelled = 'Cancelled';
}
