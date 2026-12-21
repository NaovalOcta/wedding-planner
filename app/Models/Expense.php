<?php

namespace App\Models;

use App\Enums\ExpenseSource;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'vendor_name', 'amount', 'paid_amount', 'expense_date', 'description', 'notes'])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return BelongsTo<WeddingVendor, $this> */
    public function weddingVendor(): BelongsTo
    {
        return $this->belongsTo(WeddingVendor::class);
    }

    /** @return BelongsTo<WeddingVendor, $this> */
    public function canonicalVendor(): BelongsTo
    {
        return $this->belongsTo(WeddingVendor::class, 'canonical_vendor_id');
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /** @return array<string, string|class-string<ExpenseSource>> */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:0',
            'paid_amount' => 'decimal:0',
            'expense_date' => 'immutable_date',
            'source' => ExpenseSource::class,
            'payment_history_protected' => 'boolean',
        ];
    }
}
