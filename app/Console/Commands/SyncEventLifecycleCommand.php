<?php

namespace App\Console\Commands;

use App\Actions\Events\SyncEventLifecycle;
use Illuminate\Console\Command;

class SyncEventLifecycleCommand extends Command
{
    protected $signature = 'events:sync-lifecycle';

    protected $description = 'Complete due Events under eligible Wedding parents';

    public function handle(SyncEventLifecycle $sync): int
    {
        $this->info($sync->handle().' Event(s) completed.');

        return self::SUCCESS;
    }
}
