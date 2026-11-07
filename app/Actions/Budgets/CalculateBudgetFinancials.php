<?php

namespace App\Actions\Budgets;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class CalculateBudgetFinancials
{
    /** @return array<string, string|int|bool|null> */
    public function handle(string $estimated, string $expense, string $knownPaid, int $unknownCount): array
    {
        $complete = $unknownCount === 0;
        $remaining = (string) BigDecimal::of($estimated)->minus($expense);

        return [
            'total_estimated_budget' => $estimated,
            'total_expense' => $expense,
            'remaining_budget' => $remaining,
            'is_over_budget' => str_starts_with($remaining, '-'),
            'currency' => 'idr',
            'known_paid_amount' => $knownPaid,
            'unknown_payment_expenses_count' => $unknownCount,
            'payment_data_complete' => $complete,
            'total_paid_amount' => $complete ? $knownPaid : null,
            'remaining_payment' => $complete ? (string) BigDecimal::of($expense)->minus($knownPaid) : null,
            'budget_utilization_percentage' => $this->percentage($expense, $estimated),
            'payment_progress_percentage' => $complete ? $this->percentage($knownPaid, $expense) : null,
        ];
    }

    private function percentage(string $numerator, string $denominator): ?string
    {
        return BigDecimal::of($denominator)->isZero()
            ? null
            : (string) BigDecimal::of($numerator)->multipliedBy('100')->dividedBy($denominator, 2, RoundingMode::HalfUp);
    }
}
