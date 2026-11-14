<?php

use App\Models\Budget;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../../Fixtures/GuestRsvpWorker.php';
require_once __DIR__.'/../../Fixtures/IsolatedGuestVerification.php';

test('budget update and a test cycle transition serialize on the wedding root', function (bool $transitionFirst) {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    IsolatedGuestVerification::open();
    $worker = null;
    $budgetIds = [];

    try {
        [$owner, $wedding] = guestRsvpContext();
        $budget = Budget::factory()->for($wedding)->create(['name' => 'Original']);
        $budgetIds[] = $budget->id;
        $foreign = Budget::factory()->for(Wedding::factory())->create(['name' => 'Unrelated']);
        $budgetIds[] = $foreign->id;
        $workerData = ['owner' => $owner->id, 'budget' => $budget->id];

        DB::beginTransaction();
        if (! $transitionFirst) {
            $this->actingAs($owner)->patch(route('weddings.budgets.update', [$wedding, $budget]), [
                'expected_cycle' => '1', 'name' => 'Committed budget update',
            ])->assertRedirect(route('weddings.budgets.show', [$wedding, $budget]));
            $worker = guestRsvpWorker('test-cycle-transition', $wedding, []);
        } else {
            User::query()->lockForUpdate()->findOrFail($owner->id);
            Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            $worker = guestRsvpWorker('budget-update', $wedding, $workerData);
            DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
        }
        DB::commit();

        expect($worker->wait())->toBe(0);
        expect($worker->getOutput())->toContain($transitionFirst ? 'RESULT:http:409' : 'RESULT:cycle:Committed budget update');
        expect($wedding->fresh()->planning_cycle_version)->toBe('2');
        expect($budget->fresh()->name)->toBe($transitionFirst ? 'Original' : 'Committed budget update');
        expect($foreign->fresh()->name)->toBe('Unrelated');
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Budget::query()->whereKey($budgetIds)->delete();
        IsolatedGuestVerification::close();
    }
})->with(['writer first' => [false], 'cycle first' => [true]]);
