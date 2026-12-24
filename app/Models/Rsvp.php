<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RsvpFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $responded_at
 * @property CarbonImmutable|null $confirmed_at
 */
class Rsvp extends Model
{
    /** @use HasFactory<RsvpFactory> */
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
        return ['change_count' => 'integer', 'pax_confirmed' => 'integer', 'responded_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime'];
    }
}
