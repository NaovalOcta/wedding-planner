<?php

namespace App\Enums;

enum WeddingVendorBookingStatus: string
{
    case NotBooked = 'not_booked';
    case Booked = 'booked';
    case Cancelled = 'cancelled';
}
