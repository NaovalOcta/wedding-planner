<?php

namespace Database\Seeders;

class GuestRsvpDashboardPendingReconfirmationSeeder extends GuestRsvpDashboardTestingSeeder
{
    public function run(): void
    {
        $this->assertLocalCommandMode();
        $this->seedScenario('pending-reconfirmation');
    }
}
