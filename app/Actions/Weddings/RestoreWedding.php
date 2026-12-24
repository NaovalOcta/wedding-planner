<?php

namespace App\Actions\Weddings;

use App\Actions\Guests\PreserveGuestInvitationExpiry;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RestoreWedding
{
    public function __construct(
        private DetermineWeddingLifecycleStatus $determineWeddingLifecycleStatus,
        private PreserveGuestInvitationExpiry $expiry,
    ) {}

    /**
     * Restore a cancelled wedding to its active lifecycle status based on its date range.
     */
    public function handle(Wedding $parent): Wedding
    {
        return DB::transaction(function () use ($parent): Wedding {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            if ($wedding->status !== 'Cancelled') {
                throw new InvalidArgumentException('Only cancelled weddings can be restored.');
            }

            $status = $this->determineWeddingLifecycleStatus->handle(
                $wedding->wedding_date,
                $wedding->wedding_end_date
            );

            $this->expiry->handle($wedding, now('UTC'));
            $wedding->status = $status;
            if (! $wedding->save()) {
                throw new \RuntimeException('Wedding restoration could not be saved.');
            }

            return $wedding;
        }, 3);
    }
}
