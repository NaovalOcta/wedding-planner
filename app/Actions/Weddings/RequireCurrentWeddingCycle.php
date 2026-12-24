<?php

namespace App\Actions\Weddings;

use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequireCurrentWeddingCycle
{
    public function handle(Wedding $lockedWedding, string $expectedCycle): void
    {
        if (DB::connection($lockedWedding->getConnectionName())->transactionLevel() === 0) {
            throw new \LogicException('Cycle validation requires a transaction and a locked Wedding.');
        }

        if (! self::isValid($expectedCycle)) {
            throw ValidationException::withMessages(['expected_cycle' => 'The planning cycle is invalid.']);
        }

        if (! self::isValid($lockedWedding->planning_cycle_version)) {
            throw new \LogicException('The current planning cycle is invalid.');
        }

        if ($lockedWedding->planning_cycle_version !== $expectedCycle) {
            throw new StaleWeddingCycle('The planning cycle has changed.');
        }
    }

    public static function isValid(mixed $value): bool
    {
        $maximum = '18446744073709551615';

        return is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1
            && (strlen($value) < strlen($maximum) || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) <= 0));
    }
}
