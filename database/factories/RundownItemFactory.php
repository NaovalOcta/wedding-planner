<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\RundownItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RundownItem> */
class RundownItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['event_id' => Event::factory(), 'activity_name' => fake()->sentence(3)];
    }
}
