<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\GuestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property CarbonImmutable|null $reconfirmation_issued_at
 * @property CarbonImmutable|null $reconfirmation_expires_at
 * @property CarbonImmutable|null $reconfirmation_consumed_at
 * @property int|null $reconfirmation_reserved_pax
 */
#[Fillable(['name'])]
class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /** @return BelongsTo<Wedding, $this> */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /** @return HasOne<Rsvp, $this> */
    public function rsvp(): HasOne
    {
        return $this->hasOne(Rsvp::class);
    }

    /** @return HasMany<GuestMessageDelivery, $this> */
    public function messageDeliveries(): HasMany
    {
        return $this->hasMany(GuestMessageDelivery::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'immutable_datetime',
            'reconfirmation_generation' => 'integer', 'reconfirmation_issued_at' => 'immutable_datetime', 'reconfirmation_expires_at' => 'immutable_datetime', 'reconfirmation_consumed_at' => 'immutable_datetime',
            'reconfirmation_reserved_pax' => 'integer',
            'removed_at' => 'immutable_datetime',
            'moderation_version' => 'integer',
            'requires_reconfirmation' => 'boolean',
        ];
    }
}
