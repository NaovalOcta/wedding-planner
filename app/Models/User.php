<?php

namespace App\Models;

use App\Enums\AccountStatus;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string|null $phone_number
 * @property string|null $profile_photo
 * @property string|null $password
 * @property AccountStatus $account_status
 * @property Carbon|null $deactivated_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int $auth_session_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'phone_number', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'auth_session_version'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var array<string, string> */
    protected $attributes = [
        'account_status' => AccountStatus::Active->value,
    ];

    /**
     * Get the wedding memberships associated with the user.
     *
     * @return HasMany<WeddingMember, $this>
     */
    public function weddingMemberships(): HasMany
    {
        return $this->hasMany(WeddingMember::class);
    }

    /**
     * Get the Wedding invitations received by the user.
     *
     * @return HasMany<WeddingInvitation, $this>
     */
    public function receivedWeddingInvitations(): HasMany
    {
        return $this->hasMany(WeddingInvitation::class, 'invited_user_id');
    }

    /**
     * Get the Wedding invitations sent by the user.
     *
     * @return HasMany<WeddingInvitation, $this>
     */
    public function sentWeddingInvitations(): HasMany
    {
        return $this->hasMany(WeddingInvitation::class, 'invited_by_user_id');
    }

    /**
     * Get the provider identities associated with the user.
     *
     * @return HasMany<UserAuthenticationIdentity, $this>
     */
    public function authenticationIdentities(): HasMany
    {
        return $this->hasMany(UserAuthenticationIdentity::class);
    }

    /**
     * Determine whether the user has a local password credential.
     */
    public function hasPasswordCapability(): bool
    {
        return $this->password !== null;
    }

    /**
     * Get the public URL for the stored profile photo.
     */
    public function profilePhotoUrl(): ?string
    {
        if ($this->profile_photo === null
            || preg_match('/\Aprofile-photos\/[A-Za-z0-9]{40}\.(?:jpg|jpeg|png|webp)\z/D', $this->profile_photo) !== 1) {
            return null;
        }

        try {
            $disk = Storage::disk('public');

            return $disk->exists($this->profile_photo) ? $disk->url($this->profile_photo) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Determine whether the account may participate in Wedding invitations.
     */
    public function isEligibleForWeddingInvitation(): bool
    {
        return $this->account_status === AccountStatus::Active && $this->hasVerifiedEmail();
    }

    /**
     * Determine whether the account may be reactivated at the current time.
     */
    public function mayReactivate(): bool
    {
        $deadline = $this->reactivationDeadline();

        return $this->account_status === AccountStatus::Deactivated
            && $deadline !== null
            && now('UTC')->lessThanOrEqualTo($deadline);
    }

    /**
     * Determine whether the account is eligible for permanent deletion.
     */
    public function isEligibleForPermanentDeletion(): bool
    {
        $deadline = $this->reactivationDeadline();

        return $this->account_status === AccountStatus::Deactivated
            && $deadline !== null
            && now('UTC')->greaterThan($deadline);
    }

    public function reactivationDeadline(): ?CarbonImmutable
    {
        return $this->deactivated_at?->toImmutable()->utc()->addDays((int) config('account.reactivation_window_days'));
    }

    /**
     * Send a reset notification only when the user has a local password credential.
     */
    public function sendPasswordResetNotification($token): void
    {
        if ($this->hasPasswordCapability()) {
            parent::sendPasswordResetNotification($token);
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'account_status' => AccountStatus::class,
            'password' => 'hashed',
            'auth_session_version' => 'integer',
        ];
    }
}
