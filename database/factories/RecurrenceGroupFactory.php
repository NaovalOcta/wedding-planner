<?php

namespace Database\Factories;

use App\Models\RecurrenceGroup;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecurrenceGroup> */
class RecurrenceGroupFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['wedding_id' => Wedding::factory(), 'anchor_date' => '2027-01-15', 'recurrence_interval' => 1, 'recurrence_unit' => 'month', 'recurrence_count' => 3];
    }
}
