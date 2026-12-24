<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PhoneVerificationChallengeFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $resend_available_at
 * @property CarbonImmutable|null $invalidated_at
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $proof_expires_at
 * @property CarbonImmutable|null $consumed_at
 * @property CarbonImmutable|null $recovery_expires_at
 */
#[Hidden(['phone_normalized', 'session_binding_hash', 'otp_digest', 'provider_reference', 'proof_digest', 'completed_operation_id', 'completed_payload_digest'])]
class PhoneVerificationChallenge extends Model
{
    /** @use HasFactory<PhoneVerificationChallengeFactory> */
    use HasFactory;

    use HasUuids;

    public $timestamps = false;

    /** @return BelongsTo<Wedding, $this> */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reconfirmation_guest_id' => 'integer', 'reconfirmation_generation' => 'integer',
            'invitation_generation' => 'integer', 'moderation_version' => 'integer', 'failed_attempts' => 'integer',
            'issued_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'resend_available_at' => 'immutable_datetime',
            'invalidated_at' => 'immutable_datetime', 'verified_at' => 'immutable_datetime', 'proof_expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime', 'recovery_expires_at' => 'immutable_datetime',
        ];
    }
}
