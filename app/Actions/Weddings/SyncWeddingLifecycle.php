<?php

namespace App\Actions\Weddings;

use App\Models\Wedding;
use Carbon\CarbonInterface;
use DateTimeInterface;

class SyncWeddingLifecycle
{
    public function __construct(
        private DetermineWeddingLifecycleStatus $determineWeddingLifecycleStatus
    ) {}

    /**
     * Synchronize the operational lifecycle status of all eligible active weddings.
     *
     * @return int The number of weddings whose status was updated.
     */
    public function handle(CarbonInterface|DateTimeInterface|string|null $currentDate = null): int
    {
        $updatedCount = 0;

        Wedding::query()
            ->whereIn('status', ['Planning', 'In Progress', 'Completed'])
            ->where('onboarding_status', 'completed')
            ->chunkById(100, function ($weddings) use ($currentDate, &$updatedCount): void {
                /** @var Wedding $wedding */
                foreach ($weddings as $wedding) {
                    $expectedStatus = $this->determineWeddingLifecycleStatus->handle(
                        $wedding->wedding_date,
                        $wedding->wedding_end_date,
                        $currentDate
                    );

                    if ($wedding->status !== $expectedStatus) {
                        $wedding->update(['status' => $expectedStatus]);
                        $updatedCount++;
                    }
                }
            });

        return $updatedCount;
    }
}
