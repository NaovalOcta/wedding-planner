<?php

namespace App\Models;

use Database\Factories\BudgetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'estimated_amount', 'notes'])]
class Budget extends Model
{
    /** @use HasFactory<BudgetFactory> */
    use HasFactory;

    public $timestamps = false;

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

    /** @param Builder<Budget> $query */
    #[Scope]
    protected function withExpenseTotals(Builder $query): void
    {
        $query->select('budgets.*')->withCount('expenses')->withSum('expenses as total_expense', 'amount')
            ->selectRaw('estimated_amount - COALESCE((SELECT SUM(amount) FROM expenses WHERE expenses.budget_id = budgets.id), 0) AS remaining_budget');
    }

    /** @return array{estimated_amount: 'decimal:0'} */
    protected function casts(): array
    {
        return ['estimated_amount' => 'decimal:0'];
    }
}
