<?php

return [
    'transport' => env('GUEST_RSVP_TRANSPORT', 'disabled'),
    'limits' => [
        'phone_quarter_hour' => (int) env('GUEST_OTP_PHONE_QUARTER_HOUR', 3),
        'phone_day' => (int) env('GUEST_OTP_PHONE_DAY', 10),
        'ip_quarter_hour' => (int) env('GUEST_OTP_IP_QUARTER_HOUR', 30),
        'wedding_quarter_hour' => (int) env('GUEST_OTP_WEDDING_QUARTER_HOUR', 100),
        'global_quarter_hour' => (int) env('GUEST_OTP_GLOBAL_QUARTER_HOUR', 500),
    ],
];
