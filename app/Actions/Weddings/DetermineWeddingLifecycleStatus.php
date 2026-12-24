<?php

namespace App\Actions\Weddings;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Carbon;

class DetermineWeddingLifecycleStatus
{
    /**
     * Determine the lifecycle status of a wedding based on its date range.
     *
     * @return 'Planning'|'In Progress'|'Completed'
     */
    public function handle(
        CarbonInterface|DateTimeInterface|string $weddingDate,
        CarbonInterface|DateTimeInterface|string $weddingEndDate,
        CarbonInterface|DateTimeInterface|string|null $currentDate = null
    ): string {
        $today = Carbon::parse($currentDate, 'Asia/Jakarta')->setTimezone('Asia/Jakarta')->format('Y-m-d');
        $startDate = $this->normalizeDate($weddingDate);
        $endDate = $this->normalizeDate($weddingEndDate);

        return match (true) {
            $today < $startDate => 'Planning',
            $today <= $endDate => 'In Progress',
            default => 'Completed',
        };
    }

    private function normalizeDate(CarbonInterface|DateTimeInterface|string $date): string
    {
        if ($date instanceof DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        return Carbon::parse($date)->format('Y-m-d');
    }
}
