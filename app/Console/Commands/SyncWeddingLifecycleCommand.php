<?php

namespace App\Console\Commands;

use App\Actions\Weddings\SyncWeddingLifecycle;
use Illuminate\Console\Command;

class SyncWeddingLifecycleCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'weddings:sync-lifecycle {--date= : The date to synchronize for (Y-m-d)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize wedding lifecycle statuses based on current date and wedding date range';

    /**
     * Execute the console command.
     */
    public function handle(SyncWeddingLifecycle $syncWeddingLifecycle): int
    {
        $date = $this->option('date');
        $updatedCount = $syncWeddingLifecycle->handle(is_string($date) ? $date : null);

        $this->info("Successfully synchronized wedding lifecycles. {$updatedCount} wedding(s) updated.");

        return self::SUCCESS;
    }
}
