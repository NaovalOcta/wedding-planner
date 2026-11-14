<?php

namespace App\Actions\Weddings;

/**
 * Baseline RSVP cycle settings applied whenever a Wedding planning cycle is
 * initialized (initial creation, re-onboarding after a reset) or cleared
 * (Wedding Reset). Capacity starts from a positive estimate, or stays
 * unbounded for zero/null. Defaults follow the approved baseline:
 * maximum 2 pax per RSVP and a 15-day RSVP deadline.
 */
final class InitializeWeddingCycle
{
    /**
     * @return array{rsvp_capacity_enabled: bool, rsvp_capacity: int|null, rsvp_max_pax: int, rsvp_deadline_days_before: int}
     */
    public static function forEstimate(?int $estimate): array
    {
        $positive = $estimate !== null && $estimate > 0;

        return [
            'rsvp_capacity_enabled' => $positive,
            'rsvp_capacity' => $positive ? $estimate : null,
            'rsvp_max_pax' => 2,
            'rsvp_deadline_days_before' => 15,
        ];
    }
}
