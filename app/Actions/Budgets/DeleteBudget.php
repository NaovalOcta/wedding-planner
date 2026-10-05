<?php

namespace App\Actions\Budgets;

use App\Models\Budget;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteBudget
{
    public function handle(User $user, Budget $budget): void
    {
        DB::transaction(function () use ($user, $budget): void {
            $persisted = Budget::query()->findOrFail($budget->id);
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            Gate::forUser($user)->authorize('update', $wedding);
            $wedding->budgets()->lockForUpdate()->findOrFail($persisted->id)->delete();
        });
    }
}
