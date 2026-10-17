<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Appointment> */
class AppointmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['wedding_id' => Wedding::factory(), 'wedding_vendor_id' => null,
            'title' => 'Vendor consultation', 'start_at' => '2027-01-15 10:00:00', 'duration' => 60,
            'location' => 'Venue', 'status' => 'upcoming', 'recurrence_enabled' => false, 'reminder_enabled' => false];
    }
}
