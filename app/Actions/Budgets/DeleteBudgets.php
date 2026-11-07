<?php

namespace App\Actions\Budgets;

use App\Concerns\BudgetBulkDeletionRules;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeleteBudgets
{
    use BudgetBulkDeletionRules;

    /** @param list<string> $ids */
    public function handle(User $user, Wedding $wedding, array $ids): void
    {
        $validated = Validator::make(['budget_ids' => $ids], $this->bulkDeletionRules())->validate();

        DB::transaction(function () use ($user, $wedding, $validated): void {
            $currentWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            Gate::forUser($user)->authorize('update', $currentWedding);
            $budgets = $currentWedding->budgets()->whereIn('id', $validated['budget_ids'])->orderBy('id')->lockForUpdate()->get();
            if ($budgets->count() !== count($validated['budget_ids'])) {
                throw ValidationException::withMessages(['budget_ids' => 'Pilihan Budget berubah atau tidak tersedia. Muat ulang data.']);
            }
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
