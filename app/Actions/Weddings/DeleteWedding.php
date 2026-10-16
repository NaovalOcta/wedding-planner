<?php

namespace App\Actions\Weddings;

use App\Models\Wedding;
use InvalidArgumentException;

class DeleteWedding
{
    /**
     * Soft delete a cancelled wedding.
     */
    public function handle(Wedding $wedding): bool
    {
        if ($wedding->status !== 'Cancelled') {
            throw new InvalidArgumentException('Only cancelled weddings can be deleted.');
        }

        return (bool) $wedding->delete();
    }
}
