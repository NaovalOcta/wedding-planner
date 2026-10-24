<?php

namespace App\Actions\Weddings;

use App\Models\Wedding;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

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
                    $updatedCount += DB::transaction(function () use ($wedding, $currentDate): int {
                        $wedding = Wedding::query()->lockForUpdate()->find($wedding->id);
                        if ($wedding === null || $wedding->onboarding_status !== 'completed'
                            || ! in_array($wedding->status, ['Planning', 'In Progress', 'Completed'], true)) {
                            return 0;
                        }
                        $expectedStatus = $this->determineWeddingLifecycleStatus->handle(
                            $wedding->wedding_date,
                            $wedding->wedding_end_date,
                            $currentDate
                        );

                        if ($wedding->status !== $expectedStatus) {
                            if (! $wedding->update(['status' => $expectedStatus])) {
                                throw new RuntimeException('Wedding lifecycle synchronization was refused.');
                            }

                            return 1;
                        }

                        return 0;
                    }, 3);
                }
            });

        return $updatedCount;
    }
}
