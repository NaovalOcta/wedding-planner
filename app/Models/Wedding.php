<?php

namespace App\Models;

use Database\Factories\WeddingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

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
class Wedding extends Model
{
    /** @use HasFactory<WeddingFactory> */
    use HasFactory;

    use SoftDeletes;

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
            'wedding_date' => 'date',
            'wedding_end_date' => 'date',
            'rsvp_deadline_days_before' => 'integer',
            'initial_guest_count' => 'integer',
        ];
    }
}
