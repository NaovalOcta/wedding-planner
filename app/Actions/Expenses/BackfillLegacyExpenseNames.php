<?php

namespace App\Actions\Expenses;

use App\Models\Budget;
use App\Models\Expense;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Deterministically classify a legacy Expense Name without touching the
 * original Description, Vendor snapshot, money or date.
 *
 * A meaningful Description supplies the name, Unicode-safe up to the column
 * limit. Blank or unusable text falls back to a stable administrative label.
 */
class BackfillLegacyExpenseNames
{
    /**
     * @return array{classified: int, meaningful: int, fallback: int, applied: int, ids: list<string>}
     */
    public function handle(Wedding $wedding, bool $apply = false): array
    {
        if ($apply) {
            if (DB::transactionLevel() === 0) {
                throw new LogicException('Applying legacy Expense names requires a Wedding transaction.');
            }
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        }

        $expenses = $this->pending($wedding->id);
        $meaningful = 0;
        $fallback = 0;
        $applied = 0;

        if ($apply) {
            Budget::query()->whereIn('id', $expenses->pluck('budget_id')->unique()->sort()->values())
                ->orderBy('id')->lockForUpdate()->get(['id']);
        }

        foreach ($expenses as $expense) {
            $name = $this->name($expense);
            if ($name === $this->fallbackName($expense)) {
                $fallback++;
            } else {
                $meaningful++;
            }

            if (! $apply) {
                continue;
            }

            $locked = Expense::query()
                ->whereHas('budget', fn ($query) => $query->where('wedding_id', $wedding->id))
                ->whereKey($expense->id)
                ->lockForUpdate()
                ->first();
            if ($locked === null || ! $this->isPending($locked->name)) {
                continue;
            }
            $locked->name = $name;
            if (! $locked->save()) {
                throw new \RuntimeException('A legacy Expense Name could not be classified.');
            }
            $applied++;
        }

        return [
            'classified' => $expenses->count(),
            'meaningful' => $meaningful,
            'fallback' => $fallback,
            'applied' => $applied,
            'ids' => $expenses->pluck('id')->map(fn (mixed $id): string => (string) $id)->values()->all(),
        ];
    }

    /** @return Collection<int, Expense> */
    private function pending(int $weddingId): Collection
    {
        return Expense::query()
            ->whereHas('budget', fn ($query) => $query->where('wedding_id', $weddingId))
            ->orderBy('id')
            ->get()
            ->filter(fn (Expense $expense): bool => $this->isPending($expense->name))
            ->values();
    }

    private function isPending(mixed $name): bool
    {
        return $name === null || (is_string($name) && preg_match('/[^\s\p{Z}]/u', $name) !== 1);
    }

    private function name(Expense $expense): string
    {
        $description = (string) $expense->description;
        $normalized = trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $description));
        if ($normalized !== '' && preg_match('/[^\s\p{Z}]/u', $normalized) === 1) {
            return mb_substr($normalized, 0, 255, 'UTF-8');
        }

        return $this->fallbackName($expense);
    }

    private function fallbackName(Expense $expense): string
    {
        return 'Pengeluaran lama #'.$expense->id;
    }
}
