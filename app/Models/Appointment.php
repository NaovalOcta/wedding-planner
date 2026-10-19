<?php

namespace App\Models;

use App\Enums\AppointmentReminderPreset;
use Carbon\CarbonImmutable;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read CarbonImmutable $appointment_date
 * @property-write CarbonImmutable|string $appointment_date
 * @property ?string $start_time
 * @property ?int $recurrence_group_id
 * @property ?int $recurrence_sequence
 * @property bool $is_cancelled
 * @property AppointmentReminderPreset $reminder_preset
 */
#[Fillable(['title', 'description', 'location', 'appointment_date', 'start_time', 'duration', 'reminder_preset'])]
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

    /** @return BelongsTo<RecurrenceGroup, $this> */
    public function recurrenceGroup(): BelongsTo
    {
        return $this->belongsTo(RecurrenceGroup::class);
    }

    /** @return array{appointment_date: 'immutable_date', duration: 'integer', recurrence_sequence: 'integer', is_cancelled: 'boolean', reminder_preset: AppointmentReminderPreset::class} */
    protected function casts(): array
    {
        return ['appointment_date' => 'immutable_date', 'duration' => 'integer', 'recurrence_sequence' => 'integer', 'is_cancelled' => 'boolean', 'reminder_preset' => AppointmentReminderPreset::class];
    }
}
