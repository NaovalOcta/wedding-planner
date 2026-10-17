<?php

namespace App\Models;

use Database\Factories\BudgetCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class BudgetCategory extends Model
{
    /** @use HasFactory<BudgetCategoryFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $hidden = ['category_scope_id'];

    /** @return BelongsTo<Wedding, $this> */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /** @return HasMany<WeddingVendor, $this> */
    public function weddingVendors(): HasMany
    {
        return $this->hasMany(WeddingVendor::class);
    }

    /** @return HasMany<Budget, $this> */
    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    /** @return Builder<static> */
    public static function availableFor(Wedding $wedding): Builder
    {
        return static::query()->where(function (Builder $query) use ($wedding): void {
            $query->whereNull('wedding_id')->orWhere('wedding_id', $wedding->id);
        });
    }
}
