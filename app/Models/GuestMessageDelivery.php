<?php

namespace App\Models;

use Database\Factories\GuestMessageDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Hidden(['event_key', 'provider_reference'])]
class GuestMessageDelivery extends Model
{
    /** @use HasFactory<GuestMessageDeliveryFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return BelongsTo<Guest, $this> */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'moderation_version' => 'integer', 'attempts' => 'integer', 'created_at' => 'immutable_datetime',
            'next_attempt_at' => 'immutable_datetime', 'claimed_until' => 'immutable_datetime', 'accepted_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime', 'failed_at' => 'immutable_datetime', 'suppressed_at' => 'immutable_datetime',
        ];
    }
}
