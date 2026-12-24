<?php

namespace App\Models;

use App\Enums\AppointmentRecurrenceUnit;
use Database\Factories\RecurrenceGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurrenceGroup extends Model
{
    /** @use HasFactory<RecurrenceGroupFactory> */
    use HasFactory;

    /** @return BelongsTo<Wedding, $this> */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return array{anchor_date: 'immutable_date', recurrence_interval: 'integer', recurrence_count: 'integer', recurrence_unit: AppointmentRecurrenceUnit::class} */
    protected function casts(): array
    {
        return ['anchor_date' => 'immutable_date', 'recurrence_interval' => 'integer', 'recurrence_count' => 'integer', 'recurrence_unit' => AppointmentRecurrenceUnit::class];
    }
}
