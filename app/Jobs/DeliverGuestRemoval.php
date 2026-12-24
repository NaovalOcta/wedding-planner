<?php

namespace App\Jobs;

use App\Actions\Guests\ProcessGuestRemovalDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverGuestRemoval implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public int $intentId) {}

    public function handle(ProcessGuestRemovalDelivery $delivery): void
    {
        $delivery->handle($this->intentId);
    }
}
