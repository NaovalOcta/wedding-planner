<?php

namespace App\Concerns;

use Closure;

trait BudgetBulkDeletionRules
{
    /** @return array<string, mixed> */
    protected function bulkDeletionRules(): array
    {
        return [
            'budget_ids' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'budget_ids.*' => ['bail', 'required', 'distinct:strict', function (string $attribute, mixed $value, Closure $fail): void {
                $maximum = (string) PHP_INT_MAX;
                if (! is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1
                    || strlen($value) > strlen($maximum)
                    || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) > 0)) {
                    $fail('Identitas Budget tidak valid.');
                }
            }],
        ];
    }
}
