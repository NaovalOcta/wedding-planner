<?php

namespace Database\Factories;

use App\Models\Budget;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Expense> */
class ExpenseFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['budget_id' => Budget::factory(), 'name' => 'Expense', 'vendor_name' => fake()->company(),
            'amount' => fake()->numberBetween(0, 50_000_000), 'expense_date' => '2027-01-15',
            'description' => 'Vendor service invoice', 'notes' => null, 'payment_status' => null,
            'payment_history_protected' => true];
    }
}
