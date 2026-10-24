<?php

namespace App\Actions\Weddings;

use App\Actions\Guests\PreserveGuestInvitationExpiry;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CancelWedding
{
    public function __construct(private PreserveGuestInvitationExpiry $expiry) {}

    /**
     * Cancel an active wedding.
     */
    public function handle(Wedding $parent): Wedding
    {
        return DB::transaction(function () use ($parent): Wedding {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            if ($wedding->status === 'Cancelled') {
                throw new InvalidArgumentException('Wedding is already cancelled.');
            }

            $this->expiry->handle($wedding, now('UTC'));
            $wedding->status = 'Cancelled';
            $this->expiry->handle($wedding, now('UTC'));
            if (! $wedding->save()) {
                throw new \RuntimeException('Wedding cancellation could not be saved.');
            }

            return $wedding;
        }, 3);
    }
}
