<?php

namespace App\Console\Commands;

use App\Jobs\DeliverGuestRemoval;
use App\Models\GuestMessageDelivery;
use Illuminate\Console\Command;

class DispatchGuestRemovals extends Command
{
    protected $signature = 'guests:dispatch-removals';

    protected $description = 'Recover pending Guest removal delivery work without retrying uncertain acceptance';

    public function handle(): int
    {
        $intents = GuestMessageDelivery::query()->whereIn('state', ['pending', 'not_configured', 'processing', 'unknown'])->orderByRaw("CASE state WHEN 'pending' THEN 0 WHEN 'processing' THEN 1 WHEN 'not_configured' THEN 2 ELSE 3 END")->orderBy('id')->limit(100)->get(['id']);
        foreach ($intents as $intent) {
            DeliverGuestRemoval::dispatch($intent->id)->afterCommit();
        }
        $this->info('Removal intents inspected: '.$intents->count());

        return self::SUCCESS;
    }
}
