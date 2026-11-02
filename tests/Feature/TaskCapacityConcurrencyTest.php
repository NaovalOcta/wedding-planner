<?php

use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

test('concurrent incoming tasks serialize at checklist capacity', function (string $first, string $second) {
    $connection = config('database.connections.mysql');
    expect(config('database.default'))->toBe('mysql');
    expect($connection['host'])->toBe('127.0.0.1');
    expect((string) $connection['port'])->toBe('3306');
    expect($connection['database'])->toBe('wedding_planner_testing');
    expect($connection['username'])->toBe('ctm_test');
    expect($connection['url'] ?? '')->toBeEmpty();
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->count(49)->create();
    $moving = [Task::factory()->for($wedding)->create(), Task::factory()->for($wedding)->create()];
    $processes = [];
    $output = ['', ''];

    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        foreach ([$first, $second] as $index => $operation) {
            $process = new Process([PHP_BINARY, base_path('tests/Fixtures/TaskCapacityWrite.php'), $operation, (string) $user->id, (string) $wedding->id, (string) $checklist->id, (string) $moving[$index]->id], base_path(), [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $connection['database'], 'DB_URL' => '',
                'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'],
                'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
                'CTM_TEST_WORKER' => 'capacity',
            ]);
            $processes[] = $process;
            $process->setTimeout(30)->start(function (string $type, string $chunk) use (&$output, $index): void {
                $output[$index] .= $chunk;
            });
        }
        $deadline = hrtime(true) + 15_000_000_000;
        do {
            foreach ($processes as $process) {
                $process->isRunning();
            }
            if (hrtime(true) > $deadline || ! $processes[0]->isRunning() || ! $processes[1]->isRunning()) {
                throw new RuntimeException('Concurrent writers did not both reach the Wedding lock.');
            }
            usleep(1000);
        } while (! str_contains($output[0], 'ATTEMPT') || ! str_contains($output[1], 'ATTEMPT'));
        usleep(300000);
        foreach ($output as $value) {
            expect($value)->not->toContain('ACQUIRED');
            expect($value)->not->toContain('RESULT:');
        }
        DB::commit();

        foreach ($processes as $process) {
            $process->wait();
            expect($process->getExitCode())->toBe(0);
        }
        foreach ($output as $value) {
            expect(preg_match('/LOCK_WAIT_MS:([0-9.]+)/', $value, $wait))->toBe(1);
            expect((float) $wait[1])->toBeGreaterThanOrEqual(250);
        }
        $results = array_map(fn (string $value): string => str_contains($value, 'RESULT:success') ? 'success' : (str_contains($value, 'RESULT:capacity-validation') ? 'capacity-validation' : 'unexpected'), $output);
        sort($results);
        expect($results)->toBe(['capacity-validation', 'success']);
        expect(Task::query()->where('checklist_id', $checklist->id)->count())->toBe(50);
        foreach ([$first, $second] as $index => $operation) {
            if ($operation === 'reassign' && str_contains($output[$index], 'RESULT:capacity-validation')) {
                expect($moving[$index]->fresh()->checklist_id)->toBeNull();
                expect($moving[$index]->fresh()->title)->toBe($moving[$index]->title);
            }
        }
    } finally {
        foreach ($processes as $process) {
            $process->stop();
        }
        while (DB::transactionLevel() > 0) {
            $connection = config('database.connections.mysql');
            expect(config('database.default'))->toBe('mysql');
            expect($connection['host'])->toBe('127.0.0.1');
            expect((string) $connection['port'])->toBe('3306');
            expect($connection['database'])->toBe('wedding_planner_testing');
            expect($connection['username'])->toBe('ctm_test');
            expect($connection['url'] ?? '')->toBeEmpty();
            DB::rollBack();
        }
        Task::query()->where('wedding_id', $wedding->id)->delete();
        Checklist::query()->where('wedding_id', $wedding->id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with([
    'create and create' => ['create', 'create'],
    'create and reassign' => ['create', 'reassign'],
    'reassign and reassign' => ['reassign', 'reassign'],
]);
