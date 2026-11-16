<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\WeddingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $wedding_date
 * @property Carbon|null $wedding_end_date
 * @property CarbonImmutable|null $guest_invitation_expires_at
 * @property CarbonImmutable|null $guest_invitation_invalidated_at
 */
#[Fillable([
    'wedding_name',
    'bride_name',
    'groom_name',
    'wedding_date',
    'wedding_end_date',
    'description',
    'status',
    'rsvp_deadline_days_before',
    'onboarding_status',
    'initial_guest_count',
    'venue',
    'address',
    'city',
])]
#[Hidden(['guest_invitation_token_hash', 'guest_invitation_token_encrypted'])]
class Wedding extends Model
{
    /** @use HasFactory<WeddingFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @return HasMany<Guest, $this> */
    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    /** @return HasMany<PhoneVerificationChallenge, $this> */
    public function phoneVerificationChallenges(): HasMany
    {
        return $this->hasMany(PhoneVerificationChallenge::class);
    }

    /**
     * Get the memberships associated with the wedding.
     *
     * @return HasMany<WeddingMember, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(WeddingMember::class);
    }

    /**
     * Get the invitations associated with the wedding.
     *
     * @return HasMany<WeddingInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(WeddingInvitation::class);
    }

    /** @return HasMany<WeddingVendor, $this> */
    public function weddingVendors(): HasMany
    {
        return $this->hasMany(WeddingVendor::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** @return HasMany<RecurrenceGroup, $this> */
    public function recurrenceGroups(): HasMany
    {
        return $this->hasMany(RecurrenceGroup::class);
    }

    /** @return HasMany<Budget, $this> */
    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    /** @return HasMany<BudgetCategory, $this> */
    public function budgetCategories(): HasMany
    {
        return $this->hasMany(BudgetCategory::class);
    }

    /** @return HasMany<Checklist, $this> */
    public function checklists(): HasMany
    {
        return $this->hasMany(Checklist::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planning_cycle_version' => 'string',
            'wedding_date' => 'date',
            'wedding_end_date' => 'date',
            'rsvp_deadline_days_before' => 'integer',
            'initial_guest_count' => 'integer',
            'guest_invitation_token_encrypted' => 'encrypted',
            'guest_invitation_generation' => 'integer',
            'guest_invitation_expires_at' => 'immutable_datetime',
            'guest_invitation_invalidated_at' => 'immutable_datetime',
            'rsvp_max_pax' => 'integer',
            'rsvp_capacity_enabled' => 'boolean',
            'rsvp_capacity' => 'integer',
        ];
    }
}
