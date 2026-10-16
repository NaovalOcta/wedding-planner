<?php

namespace App\Actions\Weddings;

use App\Models\Wedding;
use InvalidArgumentException;

class CancelWedding
{
    /**
     * Cancel an active wedding.
     */
    public function handle(Wedding $wedding): Wedding
    {
        if ($wedding->status === 'Cancelled') {
            throw new InvalidArgumentException('Wedding is already cancelled.');
        }

        $wedding->update([
            'status' => 'Cancelled',
        ]);

        return $wedding;
    }
}
