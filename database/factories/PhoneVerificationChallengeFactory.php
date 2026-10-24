<?php

namespace Database\Factories;

use App\Models\PhoneVerificationChallenge;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PhoneVerificationChallenge>
 */
class PhoneVerificationChallengeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'wedding_id' => Wedding::factory(),
            'phone_normalized' => '+6281234567890',
            'purpose' => 'initial',
            'session_binding_hash' => hash('sha256', fake()->uuid()),
            'invitation_generation' => 1,
            'otp_digest' => hash_hmac('sha256', '012345', 'test-fixture-key'),
            'issued_at' => now(),
            'expires_at' => now()->addMinutes(5),
            'resend_available_at' => now()->addSeconds(60),
        ];
    }
}
