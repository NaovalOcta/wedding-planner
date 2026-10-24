<?php

namespace App\Models;

use Database\Factories\RundownItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['activity_name', 'description', 'start_at', 'end_at'])]
class RundownItem extends Model
{
    /** @use HasFactory<RundownItemFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return array{start_at: 'immutable_datetime', end_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['start_at' => 'immutable_datetime', 'end_at' => 'immutable_datetime'];
    }
}
