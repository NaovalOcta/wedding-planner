<?php

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Event> */
class EventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['wedding_id' => Wedding::factory(), 'title' => fake()->sentence(3), 'status' => EventStatus::Draft, 'lock_version' => 0];
    }

    public function scheduled(): static
    {
        return $this->state(fn (): array => ['status' => EventStatus::Scheduled, 'start_at' => now()->addDay()->utc(), 'end_at' => now()->addDay()->addHour()->utc(), 'location' => 'Hall']);
    }
}
