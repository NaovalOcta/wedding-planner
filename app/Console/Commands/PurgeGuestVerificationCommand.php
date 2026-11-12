<?php

namespace App\Console\Commands;

use App\Actions\Guests\PurgeGuestVerification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('guests:purge-verification')]
#[Description('Purge eligible expired Guest verification evidence after its retention period')]
class PurgeGuestVerificationCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PurgeGuestVerification $purge): int
    {
        $counts = $purge->handle();
        $this->info('Expired challenges: '.$counts['challenges'].'; expired request reservations: '.$counts['reservations'].'.');

        return self::SUCCESS;
    }
}
