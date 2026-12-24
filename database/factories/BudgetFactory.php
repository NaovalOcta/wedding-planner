<?php

namespace Database\Factories;

use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Budget> */
class BudgetFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['wedding_id' => Wedding::factory(), 'budget_category_id' => BudgetCategory::factory(),
            'name' => fake()->words(3, true), 'estimated_amount' => fake()->numberBetween(0, 100_000_000),
            'currency' => 'idr', 'notes' => null];
    }
}
