<?php

namespace App\Models;

use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Enums\WeddingVendorPriority;
use Database\Factories\WeddingVendorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['budget_id', 'vendor_name', 'contact_person', 'phone_number', 'email', 'agreed_price', 'booking_status', 'priority', 'notes'])]
class WeddingVendor extends Model
{
    /** @use HasFactory<WeddingVendorFactory> */
    use HasFactory;

    protected $attributes = ['booking_status' => 'not_booked', 'priority' => 'low', 'payment_status' => 'unpaid'];

    protected $hidden = ['payment_status', 'marketplace_vendor_reference'];

    /** @return BelongsTo<Wedding, $this> */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /** @return BelongsTo<BudgetCategory, $this> */
    public function budgetCategory(): BelongsTo
    {
        return $this->belongsTo(BudgetCategory::class);
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** @return HasOne<Expense, $this> */
    public function canonicalExpense(): HasOne
    {
        return $this->hasOne(Expense::class, 'canonical_vendor_id');
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return array{agreed_price: 'decimal:0', booking_status: class-string<WeddingVendorBookingStatus>, priority: class-string<WeddingVendorPriority>, financial_sync_state: class-string<WeddingVendorFinancialSyncState>} */
    protected function casts(): array
    {
        return ['agreed_price' => 'decimal:0', 'booking_status' => WeddingVendorBookingStatus::class,
            'priority' => WeddingVendorPriority::class, 'financial_sync_state' => WeddingVendorFinancialSyncState::class];
    }
}
