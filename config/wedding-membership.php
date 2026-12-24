<?php

return [
    'invitation_lifetime_minutes' => env('WEDDING_INVITATION_LIFETIME_MINUTES', 30),
    'invite_attempts_per_minute' => env('WEDDING_INVITE_ATTEMPTS_PER_MINUTE', 2),
];
