<?php

namespace App\Models;

use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    /** @return BelongsTo<Wedding, $this> */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /** @return BelongsTo<WeddingVendor, $this> */
    public function weddingVendor(): BelongsTo
    {
        return $this->belongsTo(WeddingVendor::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['start_at' => 'immutable_datetime', 'recurrence_enabled' => 'boolean', 'reminder_enabled' => 'boolean'];
    }
}
