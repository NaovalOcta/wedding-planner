<?php

namespace Database\Factories;

use App\Models\BudgetCategory;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WeddingVendor> */
class WeddingVendorFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['wedding_id' => Wedding::factory(), 'budget_category_id' => BudgetCategory::factory(),
            'vendor_name' => fake()->company(), 'contact_person' => null, 'phone_number' => null,
            'email' => null, 'agreed_price' => null, 'notes' => null];
    }
}
