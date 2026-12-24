<?php

namespace App\Models;

use Database\Factories\UserAuthenticationIdentityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'provider', 'provider_user_id', 'provider_email'])]
class UserAuthenticationIdentity extends Model
{
    /** @use HasFactory<UserAuthenticationIdentityFactory> */
    use HasFactory;

    /**
     * Get the user that owns the authentication identity.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
