<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Appointment> */
class AppointmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['wedding_id' => Wedding::factory(), 'wedding_vendor_id' => null, 'title' => 'Vendor consultation', 'appointment_date' => '2027-01-15', 'start_time' => '10:00:00', 'duration' => 60, 'location' => 'Venue', 'is_cancelled' => false, 'reminder_preset' => 'none'];
    }

    public function dateOnly(): static
    {
        return $this->state(['start_time' => null, 'duration' => null]);
    }

    public function timedWithoutDuration(): static
    {
        return $this->state(['duration' => null]);
    }

    public function cancelled(): static
    {
        return $this->state(['is_cancelled' => true]);
    }

    public function inGroup(RecurrenceGroup $group, int $sequence): static
    {
        return $this->state(['wedding_id' => $group->wedding_id, 'recurrence_group_id' => $group->id, 'recurrence_sequence' => $sequence]);
    }
}
