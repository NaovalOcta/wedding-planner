<?php

namespace App\Models;

use Database\Factories\WeddingMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'wedding_id', 'role'])]
class WeddingMember extends Model
{
    /** @use HasFactory<WeddingMemberFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * Get the user associated with the membership.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the wedding associated with the membership.
     *
     * @return BelongsTo<Wedding, $this>
     */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }
}
