<?php

namespace App\Models;

use App\Enums\EventStatus;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'description', 'start_at', 'end_at', 'location'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    use SoftDeletes;

    public $timestamps = false;

    /** @return BelongsTo<Wedding, $this> */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /** @return HasMany<RundownItem, $this> */
    public function rundownItems(): HasMany
    {
        return $this->hasMany(RundownItem::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return array{status: EventStatus::class, start_at: 'immutable_datetime', end_at: 'immutable_datetime', deleted_at: 'immutable_datetime', lock_version: 'integer'} */
    protected function casts(): array
    {
        return ['status' => EventStatus::class, 'start_at' => 'immutable_datetime', 'end_at' => 'immutable_datetime', 'deleted_at' => 'immutable_datetime', 'lock_version' => 'integer'];
    }
}
