<?php

namespace App\Models;

use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorPriority;
use Database\Factories\WeddingVendorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['vendor_name', 'contact_person', 'phone_number', 'email', 'agreed_price', 'booking_status', 'priority', 'notes'])]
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

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return array{agreed_price: 'decimal:0', booking_status: WeddingVendorBookingStatus::class, priority: WeddingVendorPriority::class} */
    protected function casts(): array
    {
        return ['agreed_price' => 'decimal:0', 'booking_status' => WeddingVendorBookingStatus::class,
            'priority' => WeddingVendorPriority::class];
    }
}
