<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'wedding_id_snapshot',
    'cycle_token',
    'vendor_id_snapshot',
    'expense_id_snapshot',
    'budget_id_snapshot',
    'actor_id_snapshot',
    'actor_reference',
    'confirmed_at',
    'operation',
    'outcome',
    'amount',
    'paid_amount',
    'payment_history_protected',
    'state_fingerprint',
    'idempotency_key',
])]
class VendorObligationResolution extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:0',
            'paid_amount' => 'decimal:0',
            'payment_history_protected' => 'boolean',
            'confirmed_at' => 'immutable_datetime',
        ];
    }
}
