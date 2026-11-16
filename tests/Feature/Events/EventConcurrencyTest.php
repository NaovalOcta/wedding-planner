<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\Events\CancelEvent;
use App\Actions\Events\CreateEvent;
use App\Actions\Events\CreateRundownItem;
use App\Actions\Events\DeleteEvent;
use App\Actions\Events\DeleteRundownItem;
use App\Actions\Events\RescheduleEvent;
use App\Actions\Events\RestoreEvent;
use App\Actions\Events\SyncEventLifecycle;
use App\Actions\Events\UpdateEvent;
use App\Exceptions\EventWarningConfirmationRequired;
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require_once __DIR__.'/../../Fixtures/EventContext.php';

/** @param array<string, mixed> $data */
function eventWorker(string $operation, User $user, Wedding $wedding, int $id, array $data, string $awaitOn = 'user'): Process
{
    $process = new Process([PHP_BINARY, base_path('tests/Fixtures/EventWrite.php'), $operation, (string) $user->id, (string) $wedding->id, (string) $id, base64_encode(json_encode($data, JSON_THROW_ON_ERROR))], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'wedding_planner_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array']);
    $output = '';
    $process->setTimeout(25)->start(function (string $type, string $chunk) use (&$output): void {
        $output .= $chunk;
    });
    $deadline = hrtime(true) + 15_000_000_000;
    $marker = $awaitOn === 'user' ? 'ATTEMPT:USER' : 'ATTEMPT:WEDDING';
    while (true) {
        $running = $process->isRunning();
        if (str_contains($output, $marker) && preg_match('/CONNECTION:(\d+)/', $output, $matches)) {
            $waiting = DB::selectOne('SELECT w.REQUESTING_THREAD_ID AS waiting FROM performance_schema.data_lock_waits w JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID WHERE t.PROCESSLIST_ID = ? LIMIT 1', [(int) $matches[1]]);
            if ($waiting !== null) {
                return $process;
            }
        }
        if (! $running || hrtime(true) > $deadline) {
            $process->stop();
            throw new RuntimeException('Worker did not prove a lock wait: '.$output);
        }
        usleep(1000);
    }
}

test('Wedding date and lifecycle writers wait for the Event aggregate root lock', function (string $operation) {
    DB::rollBack();
    [$user, $wedding] = eventContext();
    $input = [...$wedding->only(['wedding_name', 'bride_name', 'groom_name', 'description', 'venue', 'address', 'city']), 'wedding_date' => '2027-01-20', 'wedding_end_date' => '2027-01-20', 'expected_cycle' => eventCycle($wedding)];
    $process = null;
    try {
        DB::beginTransaction();
        User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        Wedding::whereKey($wedding->id)->lockForUpdate()->firstOrFail();
        $process = eventWorker($operation, $user, $wedding, 0, $input, 'wedding');
        DB::commit();
        $process->wait();
        expect($process->getExitCode())->toBe(0);
        expect($process->getOutput())->toContain('RESULT:success');
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $process?->stop();
        DB::table('wedding_members')->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with(['wedding-update', 'wedding-sync']);

test('independent Event writers serialize aggregate versions membership lifecycle and cleanup with exact survivors', function (string $scenario) {
    $this->travelTo(CarbonImmutable::parse('2027-01-15T05:00:00Z'));
    DB::rollBack();
    [$user, $wedding] = eventContext();
    if ($scenario === 'account-first-write') {
        $user->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now('UTC')->subDays(31)])->save();
    }
    $event = Event::factory()->for($wedding)->create();
    $child = null;
    if (in_array($scenario, ['softdelete-first-childdelete', 'childdelete-first-delete'], true)) {
        $child = RundownItem::factory()->for($event)->create();
    }
    if (in_array($scenario, ['cancel-first-sync', 'sync-first-cancel', 'sync-first-update'], true)) {
        $event->forceFill(['status' => 'Scheduled', 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00'])->save();
    }
    if (in_array($scenario, ['restore-first-restore', 'parent-incomplete-before-restore'], true)) {
        $event->delete();
    }
    if ($scenario === 'nested-granted') {
        WeddingMember::where('user_id', $user->id)->update(['role' => 'member']);
    }
    $operation = match ($scenario) {
        'nested-revoked', 'nested-granted' => 'nested-create',
        'insert-first-delete', 'childdelete-first-delete' => 'delete',
        'delete-first-insert', 'reschedule-first-child' => 'child-create',
        'softdelete-first-childdelete' => 'child-delete',
        'two-updates', 'sync-first-update' => 'update',
        'child-first-reschedule' => 'reschedule',
        'cancel-first-sync', 'parent-cancelled-before-sync' => 'sync',
        'sync-first-cancel' => 'cancel',
        'restore-first-restore', 'parent-incomplete-before-restore' => 'restore',
        'write-first-account' => 'account-delete',
        'write-first-parent-state' => 'parent-state',
        'confirmation-first-comparator' => 'update',
        default => 'create',
    };
    $data = match ($operation) {
        // Epoch snapshot taken pre-interleave; no scenario in this matrix bumps the cycle,
        // so payloads carry a valid current epoch by design. Stale-epoch coverage lives
        // in EventEpochTest.php with explicit stale values instead.
        'child-create' => ['activity_name' => 'Worker child', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)],
        'child-delete' => ['child_id' => $child->id, 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true],
        'delete' => ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true],
        'update' => ['title' => 'Worker title', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)],
        'reschedule' => ['start_at' => null, 'end_at' => null, 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)],
        'cancel', 'restore' => ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)],
        default => ['title' => 'Worker draft', 'expected_cycle' => eventCycle($wedding)],
    };
    if ($scenario === 'parent-date-before-warning') {
        $data = eventInput(['expected_cycle' => eventCycle($wedding)]);
    }
    $preview = null;
    if (in_array($scenario, ['comparator-before-confirmation', 'confirmation-first-comparator'], true)) {
        $event->forceFill(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 06:00:00'])->save();
        try {
            app(CreateEvent::class)->handle($user, $wedding, eventInput(['expected_cycle' => eventCycle($wedding)]));
            $this->fail('Expected an overlap confirmation.');
        } catch (EventWarningConfirmationRequired $required) {
            $preview = $required->fingerprint;
        }
        if ($scenario === 'comparator-before-confirmation') {
            $data = eventInput(['expected_cycle' => eventCycle($wedding), 'acknowledged_warning_fingerprint' => $preview]);
        }
    }
    if ($scenario === 'write-first-parent-state') {
        $data = ['status' => 'Cancelled'];
    }
    if ($scenario === 'parent-cancelled-before-sync') {
        $event->forceFill(['status' => 'Scheduled', 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00'])->save();
    }
    $awaitOn = in_array($operation, ['sync', 'parent-state'], true) ? 'wedding' : 'user';
    $process = null;
    $expected = 'success';
    try {
        DB::beginTransaction();
        User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        Wedding::whereKey($wedding->id)->lockForUpdate()->firstOrFail();
        $process = eventWorker($operation, $user, $wedding, $event->id, $data, $awaitOn);
        switch ($scenario) {
            case 'nested-revoked': WeddingMember::where('user_id', $user->id)->update(['role' => 'member']);
                $expected = 'forbidden';
                break;
            case 'nested-granted': WeddingMember::where('user_id', $user->id)->update(['role' => 'owner']);
                break;
            case 'delete-first-insert': app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]);
                $expected = 'missing';
                break;
            case 'insert-first-delete': app(CreateRundownItem::class)->handle($user, $wedding, $event, ['activity_name' => 'Main child', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
                $expected = 'conflict';
                break;
            case 'softdelete-first-childdelete': app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]);
                $expected = 'missing';
                break;
            case 'childdelete-first-delete': app(DeleteRundownItem::class)->handle($user, $wedding, $event, $child, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]);
                $expected = 'conflict';
                break;
            case 'two-updates': app(UpdateEvent::class)->handle($user, $wedding, $event, ['title' => 'Main title', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
                $expected = 'conflict';
                break;
            case 'reschedule-first-child': app(RescheduleEvent::class)->handle($user, $wedding, $event, ['start_at' => null, 'end_at' => null, 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
                $expected = 'conflict';
                break;
            case 'child-first-reschedule': app(CreateRundownItem::class)->handle($user, $wedding, $event, ['activity_name' => 'Main child', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
                $expected = 'conflict';
                break;
            case 'cancel-first-sync': $this->travelTo(CarbonImmutable::parse('2027-01-15T04:59:59Z'));
                app(CancelEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
                break;
            case 'sync-first-cancel': case 'sync-first-update': app(SyncEventLifecycle::class)->handle();
                $expected = 'conflict';
                break;
            case 'restore-first-restore': app(RestoreEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
                $expected = 'missing';
                break;
            case 'parent-incomplete-before-restore': $wedding->update(['onboarding_status' => null]);
                $expected = 'forbidden';
                break;
            case 'parent-cancelled-before-write': case 'parent-cancelled-before-sync': $wedding->update(['status' => 'Cancelled']);
                $expected = $scenario === 'parent-cancelled-before-write' ? 'forbidden' : 'success';
                break;
            case 'parent-date-before-warning': $wedding->update(['wedding_date' => '2027-01-20', 'wedding_end_date' => '2027-01-20']);
                $expected = 'confirmation';
                break;
            case 'account-first-write': app(PermanentlyDeleteAccount::class)->handle($user);
                $expected = 'missing';
                break;
            case 'write-first-account': app(CreateRundownItem::class)->handle($user, $wedding, $event, ['activity_name' => 'Committed child', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
                $user->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now('UTC')->subDays(31)])->save();
                break;
            case 'comparator-before-confirmation': app(UpdateEvent::class)->handle($user, $wedding, $event, ['title' => 'Revised comparator', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
                $expected = 'confirmation';
                break;
            case 'confirmation-first-comparator': app(CreateEvent::class)->handle($user, $wedding, eventInput(['expected_cycle' => eventCycle($wedding), 'acknowledged_warning_fingerprint' => $preview]));
                $expected = 'confirmation';
                break;
            case 'write-first-parent-state': app(UpdateEvent::class)->handle($user, $wedding, $event, ['title' => 'Main title', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
                break;
        }
        DB::commit();
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getOutput());
        expect($process->getOutput())->toContain('RESULT:'.$expected."\n");
        expect($process->getOutput())->not->toContain('RESULT:error');
        if ($scenario === 'insert-first-delete') {
            expect(app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 1, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]))->toBe('soft_deleted');
            $this->assertSoftDeleted($event);
            $this->assertDatabaseCount('rundown_items', 1);
        } elseif ($scenario === 'childdelete-first-delete') {
            expect(app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 1, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]))->toBe('hard_deleted');
            $this->assertDatabaseMissing('events', ['id' => $event->id]);
        } elseif ($scenario === 'delete-first-insert' || str_contains($scenario, 'account')) {
            $this->assertDatabaseMissing('events', ['id' => $event->id]);
            $this->assertDatabaseCount('rundown_items', 0);
        } elseif ($scenario === 'softdelete-first-childdelete') {
            $this->assertSoftDeleted($event);
            $this->assertModelExists($child);
        } elseif (in_array($scenario, ['sync-first-cancel', 'sync-first-update'], true)) {
            $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Completed', 'lock_version' => 1]);
        } elseif ($scenario === 'cancel-first-sync') {
            $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Cancelled', 'lock_version' => 1]);
        } elseif (str_starts_with($scenario, 'parent-')) {
            $this->assertDatabaseHas('events', ['id' => $event->id, 'lock_version' => 0]);
        } elseif ($scenario === 'two-updates') {
            $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Main title', 'lock_version' => 1]);
        } elseif ($scenario === 'nested-revoked') {
            $this->assertDatabaseCount('events', 1);
        } elseif ($scenario === 'nested-granted') {
            $this->assertDatabaseCount('events', 2);
        } elseif ($scenario === 'comparator-before-confirmation') {
            $this->assertDatabaseCount('events', 1);
            $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Revised comparator', 'lock_version' => 1]);
        } elseif ($scenario === 'confirmation-first-comparator') {
            $this->assertDatabaseCount('events', 2);
            $this->assertDatabaseHas('events', ['id' => $event->id, 'lock_version' => 0]);
        } elseif ($scenario === 'write-first-parent-state') {
            $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Main title', 'lock_version' => 1]);
            $this->assertDatabaseHas('weddings', ['id' => $wedding->id, 'status' => 'Cancelled']);
        }
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $process?->stop();
        $ids = DB::table('events')->where('wedding_id', $wedding->id)->pluck('id');
        DB::table('event_guest')->whereIn('event_id', $ids)->delete();
        DB::table('tasks')->where('wedding_id', $wedding->id)->delete();
        DB::table('rundown_items')->whereIn('event_id', $ids)->delete();
        DB::table('events')->whereIn('id', $ids)->delete();
        DB::table('wedding_members')->where('wedding_id', $wedding->id)->delete();
        DB::table('weddings')->where('id', $wedding->id)->delete();
        DB::table('users')->where('id', $user->id)->delete();
        DB::beginTransaction();
    }
})->with(['nested-revoked', 'nested-granted', 'delete-first-insert', 'insert-first-delete', 'softdelete-first-childdelete', 'childdelete-first-delete', 'two-updates', 'reschedule-first-child', 'child-first-reschedule', 'cancel-first-sync', 'sync-first-cancel', 'sync-first-update', 'restore-first-restore', 'parent-incomplete-before-restore', 'parent-cancelled-before-write', 'parent-cancelled-before-sync', 'parent-date-before-warning', 'account-first-write', 'write-first-account', 'comparator-before-confirmation', 'confirmation-first-comparator', 'write-first-parent-state']);
