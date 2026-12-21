<?php

namespace App\Actions\Budgets;

use App\Concerns\BudgetBulkDeletionRules;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class DeleteBudgets
{
    use BudgetBulkDeletionRules;

    public function __construct(private LockBudgetDeletionReferences $references) {}

    /** @param list<string> $ids */
    public function handle(User $user, Wedding $wedding, array $ids): void
    {
        $validated = Validator::make(['budget_ids' => $ids], $this->bulkDeletionRules())->validate();

        DB::transaction(function () use ($user, $wedding, $validated): void {
            $currentWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            Gate::forUser($user)->authorize('update', $currentWedding);
            $budgets = $this->references->handle($currentWedding, $validated['budget_ids']);
            foreach ($budgets as $budget) {
                Gate::forUser($user)->authorize('delete', $budget);
            }
            foreach ($budgets as $budget) {
                if (! $budget->delete()) {
                    throw new RuntimeException('Budget could not be deleted.');
                }
            }
        });
    }
}
