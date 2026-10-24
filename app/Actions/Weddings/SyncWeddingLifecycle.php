<?php

namespace App\Actions\Weddings;

use App\Actions\Guests\PreserveGuestInvitationExpiry;
use App\Models\Wedding;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class SyncWeddingLifecycle
{
    public function __construct(
        private DetermineWeddingLifecycleStatus $determineWeddingLifecycleStatus,
        private PreserveGuestInvitationExpiry $expiry,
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
                        if ($wedding === null || ! in_array($wedding->status, ['Planning', 'In Progress', 'Completed'], true) || $wedding->onboarding_status !== 'completed') {
                            return 0;
                        }
                        $expectedStatus = $this->determineWeddingLifecycleStatus->handle(
                            $wedding->wedding_date,
                            $wedding->wedding_end_date,
                            $currentDate
                        );

                        $changed = $wedding->status !== $expectedStatus;
                        $this->expiry->handle($wedding, now('UTC'));
                        $wedding->status = $expectedStatus;
                        if ($wedding->isDirty()) {
                            if (! $wedding->save()) {
                                throw new \RuntimeException('Wedding lifecycle could not be saved.');
                            }
                        }

                        return $changed ? 1 : 0;
                    }, 3);
                }
            });

        return $updatedCount;
    }
}
