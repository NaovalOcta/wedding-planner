<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

/** @return array{User, Wedding} */
function appointmentContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}
/** @return array<string, mixed> */
function appointmentInput(array $overrides = []): array
{
    return ['expected_cycle' => '1', ...['title' => 'Consultation', 'location' => 'Venue', 'appointment_date' => '2027-01-15', 'start_time' => '10:00', 'duration' => 60], ...$overrides];
}
