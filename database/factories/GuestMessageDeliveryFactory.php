<?php

namespace Database\Factories;

use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestMessageDelivery>
 */
class GuestMessageDeliveryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'guest_id' => Guest::factory()->removed(),
            'moderation_version' => 1,
            'reason_code' => 'NOT_RECOGNIZED',
            'template_version' => '1',
            'event_key' => fake()->uuid(),
            'created_at' => now(),
        ];
    }
}
