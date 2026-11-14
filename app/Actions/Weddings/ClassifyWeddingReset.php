<?php

namespace App\Actions\Weddings;

use App\Models\Wedding;
use Illuminate\Validation\ValidationException;

class ClassifyWeddingReset
{
    public function handle(Wedding $lockedWedding, string $expectedCycle): string
    {
        if (! RequireCurrentWeddingCycle::isValid($expectedCycle)) {
            throw ValidationException::withMessages(['expected_cycle' => 'The planning cycle is invalid.']);
        }
        $current = $lockedWedding->planning_cycle_version;
        if (! RequireCurrentWeddingCycle::isValid($current)) {
            throw new \LogicException('The current planning cycle is invalid.');
        }
        if ($current === $expectedCycle && $lockedWedding->onboarding_status === 'completed' && $current !== '18446744073709551615') {
            return 'new';
        }
        if ($expectedCycle !== '18446744073709551615' && $lockedWedding->onboarding_status === 'incomplete' && $current === $this->increment($expectedCycle)) {
            return 'replay';
        }
        throw new StaleWeddingCycle('The planning cycle has changed.');
    }

    private function increment(string $value): string
    {
        for ($position = strlen($value) - 1; $position >= 0; $position--) {
            if ($value[$position] !== '9') {
                $value[$position] = chr(ord($value[$position]) + 1);

                return $value;
            }
            $value[$position] = '0';
        }

        return '1'.$value;
    }
}
