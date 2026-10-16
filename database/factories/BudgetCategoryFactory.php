<?php

namespace Database\Factories;

use App\Models\BudgetCategory;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BudgetCategory> */
class BudgetCategoryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['name' => fake()->unique()->words(3, true), 'wedding_id' => null];
    }

    public function custom(Wedding $wedding): static
    {
        return $this->state(fn (array $attributes): array => ['wedding_id' => $wedding->id]);
    }
}
