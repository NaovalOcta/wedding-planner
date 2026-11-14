<?php

namespace App\Concerns;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use Closure;

/**
 * Shared expected_cycle rule for HTTP writer form requests.
 *
 * Validation sees the request body only (JSON payload or form fields), never
 * the query string, so an epoch cannot be smuggled through `?expected_cycle=`.
 */
trait ExpectsPlanningCycle
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->getInputSource()->all();
    }

    /** @return array<string, array<int, mixed>> */
    protected function planningCycleRules(): array
    {
        return ['expected_cycle' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
            if (! RequireCurrentWeddingCycle::isValid($value)) {
                $fail('The planning cycle is invalid.');
            }
        }]];
    }
}
