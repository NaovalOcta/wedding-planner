<?php

namespace Database\Factories;

use App\Models\Checklist;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Checklist> */
class ChecklistFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['wedding_id' => Wedding::factory(), 'title' => fake()->sentence(3), 'description' => fake()->paragraph()];
    }
}
