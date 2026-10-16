<?php

namespace App\Actions\Weddings;

use App\Models\Wedding;
use InvalidArgumentException;

class RestoreWedding
{
    public function __construct(
        private DetermineWeddingLifecycleStatus $determineWeddingLifecycleStatus
    ) {}

    /**
     * Restore a cancelled wedding to its active lifecycle status based on its date range.
     */
    public function handle(Wedding $wedding): Wedding
    {
        if ($wedding->status !== 'Cancelled') {
            throw new InvalidArgumentException('Only cancelled weddings can be restored.');
        }

        $status = $this->determineWeddingLifecycleStatus->handle(
            $wedding->wedding_date,
            $wedding->wedding_end_date
        );

        $wedding->update([
            'status' => $status,
        ]);

        return $wedding;
    }
}
