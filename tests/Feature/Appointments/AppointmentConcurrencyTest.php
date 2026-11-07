<?php

use App\Actions\Appointments\CalculateAppointmentPeriod;
use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\DeleteAppointment;
use App\Actions\Appointments\DeleteRecurrenceGroup;
use App\Actions\Appointments\UpdateAppointment;
use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Models\Appointment;
use App\Models\BudgetCategory;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

/** @param array<string,mixed> $data */
function appointmentWorker(string $operation, User $user, Wedding $wedding, int $id, array $data, bool $mustWait = true): Process
{
    $process = new Process([PHP_BINARY, base_path('tests/Fixtures/AppointmentWrite.php'), $operation, (string) $user->id, (string) $wedding->id, (string) $id, base64_encode(json_encode($data, JSON_THROW_ON_ERROR))], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'wedding_planner_testing', 'DB_URL' => '']);
    $output = '';
    try {
        $process->setTimeout(25)->start(function (string $type, string $chunk) use (&$output): void {
            $output .= $chunk;
        });
        if (! $mustWait) {
            return $process;
        }
        $deadline = hrtime(true) + 15_000_000_000;
        while (true) {
            $running = $process->isRunning();
            if (str_contains($output, 'ATTEMPT') && preg_match('/CONNECTION:(\d+)/', $output, $matches)) {
                foreach (DB::select('SHOW FULL PROCESSLIST') as $session) {
                    // The caller holds the Wedding root lock: this outstanding locking read cannot complete until it releases that lock.
                    if ((int) $session->Id === (int) $matches[1]
                        && $session->db === 'wedding_planner_testing'
                        && $session->Command !== 'Sleep'
                        && (int) $session->Time >= 1
                        && str_contains(strtolower($session->Info ?? ''), '`weddings`')
                        && str_contains(strtolower($session->Info ?? ''), 'for update')) {
                        return $process;
                    }
                }
            }
            if (! $running || hrtime(true) > $deadline) {
                throw new RuntimeException('Worker did not prove an actual Wedding lock wait: '.$output);
            }
            usleep(1000);
        }
    } catch (Throwable $exception) {
        try {
            if (preg_match('/CONNECTION:(\d+)/', $output, $matches)) {
                try {
                    DB::unprepared('KILL CONNECTION '.(int) $matches[1]);
                } catch (QueryException $cleanupException) {
                    if (($cleanupException->errorInfo[1] ?? null) !== 1094) {
                        throw $cleanupException;
                    }
                }
            }
        } finally {
            $process->stop();
        }

        throw $exception;
    }
}

test('worker synchronization failure closes its database session before fixture cleanup', function () {
    DB::rollBack();
    [$user, $wedding] = appointmentContext();
    $workerIds = [];
    $failInspection = true;
    config(['database.connections.appointment_observer' => config('database.connections.mysql')]);
    $observerId = (int) DB::connection('appointment_observer')->selectOne('SELECT CONNECTION_ID() AS id')->id;

    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $existingSessionIds = array_map(fn (object $session): int => (int) $session->Id, DB::select('SHOW FULL PROCESSLIST'));
        DB::connection()->beforeExecuting(function (string $sql) use (&$failInspection, &$workerIds, $existingSessionIds): void {
            if ($sql === 'SHOW FULL PROCESSLIST' && $failInspection) {
                $failInspection = false;
                foreach (DB::connection()->getPdo()->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_OBJ) as $session) {
                    if (! in_array((int) $session->Id, $existingSessionIds, true) && $session->db === 'wedding_planner_testing') {
                        $workerIds[] = (int) $session->Id;
                    }
                }
                throw new RuntimeException('Forced worker inspection failure.');
            }
        });

        expect(fn () => appointmentWorker('create', $user, $wedding, 0, appointmentInput()))
            ->toThrow(RuntimeException::class, 'Forced worker inspection failure.');
        expect($workerIds)->toHaveCount(1);

        $deadline = hrtime(true) + 2_000_000_000;
        do {
            $remaining = array_filter(DB::select('SHOW FULL PROCESSLIST'), fn (object $session): bool => in_array((int) $session->Id, $workerIds, true));
            if ($remaining === []) {
                break;
            }
            usleep(1000);
        } while (hrtime(true) < $deadline);
        expect($remaining)->toBeEmpty();
        expect((int) DB::connection('appointment_observer')->selectOne('SELECT CONNECTION_ID() AS id')->id)->toBe($observerId);
        $this->assertDatabaseMissing('appointments', ['wedding_id' => $wedding->id]);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Appointment::query()->where('wedding_id', $wedding->id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::purge('appointment_observer');
        DB::beginTransaction();
    }
});

test('independent processes serialize scheduling authority release and dependency deletion with exact business outcomes', function (string $scenario) {
    DB::rollBack();
    $user = User::factory()->create();
    if (str_contains($scenario, 'account')) {
        $user->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now('UTC')->subDays(31)])->save();
    }
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $scenario === 'nested-granted' ? 'member' : 'owner']);
    $first = null;
    $second = null;
    $group = null;
    $vendor = null;
    $categoryId = null;
    $process = null;
    if (! in_array($scenario, ['create-create', 'create-reschedule', 'recurrence-create', 'revoked', 'nested-revoked', 'nested-granted', 'cancelled', 'account-first', 'write-first-account', 'recurrence-first-account', 'standalone-recurrence'], true)) {
        $first = Appointment::factory()->for($wedding)->create(['start_time' => $scenario === 'reschedule-reschedule' ? '11:00:00' : '10:00:00']);
    }
    if (in_array($scenario, ['create-reschedule', 'reschedule-reschedule'], true)) {
        $second = Appointment::factory()->for($wedding)->create(['start_time' => '12:00:00']);
    }
    if (str_contains($scenario, 'group')) {
        $group = RecurrenceGroup::factory()->for($wedding)->create();
        $first->recurrenceGroup()->associate($group);
        $first->recurrence_sequence = 1;
        $first->save();
    }
    if (str_contains($scenario, 'vendor')) {
        $vendor = WeddingVendor::factory()->for($wedding)->create();
        $categoryId = $vendor->budget_category_id;
        $first->weddingVendor()->associate($vendor);
        $first->save();
    }
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $operation = match ($scenario) {
            'create-reschedule','reschedule-reschedule','latest','group-first','vendor-first' => 'update','create-first-cancel' => 'cancel','create-first-delete' => 'delete','update-first-group','create-first-group-delete' => 'group-delete','detach-first-vendor' => 'vendor-delete','write-first-account','recurrence-first-account' => 'account-delete','nested-revoked','nested-granted' => 'nested-create',default => 'create'
        };
        $id = match ($operation) {
            'update' => $second?->id ?? $first?->id ?? 0,'cancel','delete' => $first->id,'group-delete' => $group->id,'vendor-delete' => $vendor->id,default => 0
        };
        $data = $operation === 'update' ? (in_array($scenario, ['create-reschedule', 'reschedule-reschedule'], true) ? ['start_time' => '10:00:00'] : ['title' => 'Worker title']) : appointmentInput();
        if ($scenario === 'recurrence-create') {
            $data['appointment_date'] = '2027-01-17';
        }
        if ($scenario === 'standalone-recurrence') {
            $data = appointmentInput(['recurrence_enabled' => true, 'recurrence_count' => 3, 'recurrence_interval' => 1, 'recurrence_unit' => 'day']);
        }
        $process = appointmentWorker($operation, $user, $wedding, $id, $data);
        $expected = 'success';
        switch ($scenario) {
            case 'create-create':case 'create-reschedule':app(CreateAppointment::class)->handle($user, $wedding, appointmentInput());
                $expected = 'validation:appointment_date';
                break;
            case 'reschedule-reschedule':app(UpdateAppointment::class)->handle($user, $first, ['start_time' => '10:00:00']);
                $expected = 'validation:appointment_date';
                break;
            case 'recurrence-create':app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['recurrence_enabled' => true, 'recurrence_count' => 3, 'recurrence_interval' => 1, 'recurrence_unit' => 'day']));
                $expected = 'validation:appointment_date';
                break;
            case 'standalone-recurrence':app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['appointment_date' => '2027-01-17']));
                $expected = 'validation:appointment_date';
                break;
            case 'group-delete-first-create':app(DeleteRecurrenceGroup::class)->handle($user, $group);
                break;
            case 'create-first-group-delete':expect(fn () => app(CreateAppointment::class)->handle($user, $wedding, appointmentInput()))->toThrow(ValidationException::class);
                break;
            case 'recurrence-first-account':app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['recurrence_enabled' => true, 'recurrence_count' => 3, 'recurrence_interval' => 1, 'recurrence_unit' => 'day']));
                break;
            case 'cancel-first':app(CancelAppointment::class)->handle($user, $first);
                break;
            case 'delete-first':app(DeleteAppointment::class)->handle($user, $first);
                break;
            case 'create-first-cancel':case 'create-first-delete':expect(fn () => app(CreateAppointment::class)->handle($user, $wedding, appointmentInput()))->toThrow(ValidationException::class);
                break;
            case 'group-first':app(DeleteRecurrenceGroup::class)->handle($user, $group);
                $expected = 'missing';
                break;
            case 'update-first-group':app(UpdateAppointment::class)->handle($user, $first, ['title' => 'Holder title']);
                break;
            case 'detach-first-vendor':app(UpdateAppointment::class)->handle($user, $first, ['wedding_vendor_id' => null]);
                break;
            case 'vendor-first':app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]);
                $expected = 'missing';
                break;
            case 'account-first':app(PermanentlyDeleteAccount::class)->handle($user);
                $expected = 'missing';
                break;
            case 'write-first-account':app(CreateAppointment::class)->handle($user, $wedding, appointmentInput());
                break;
            case 'revoked':case 'nested-revoked':WeddingMember::query()->where('user_id', $user->id)->delete();
                $expected = 'forbidden';
                break;
            case 'nested-granted':WeddingMember::query()->where('user_id', $user->id)->update(['role' => 'owner']);
                break;
            case 'cancelled':Wedding::query()->whereKey($wedding->id)->update(['status' => 'Cancelled']);
                $expected = 'forbidden';
                break;
            case 'latest':app(UpdateAppointment::class)->handle($user, $first, ['duration' => 120]);
                break;
        }
        DB::commit();
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        preg_match('/RESULT:([^\r\n]+)/', $process->getOutput(), $result);
        expect($result[1] ?? null)->toBe($expected);
        $rows = Appointment::query()->where('wedding_id', $wedding->id)->where('is_cancelled', false)->get();
        $periods = [];
        foreach ($rows as $row) {
            $period = app(CalculateAppointmentPeriod::class)->handle($row->appointment_date->format('Y-m-d'), $row->start_time, $row->duration);
            foreach ($periods as $other) {
                expect($period['start'] < $other['end'] && $other['start'] < $period['end'])->toBeFalse();
            }$periods[] = $period;
        }
        if ($scenario === 'latest') {
            expect($first->fresh()->duration)->toBe(120)->and($first->fresh()->title)->toBe('Worker title');
        }
        if ($scenario === 'detach-first-vendor') {
            $this->assertModelExists($first);
            $this->assertModelMissing($vendor);
        }
        if (str_contains($scenario, 'account')) {
            $this->assertModelMissing($user);
            $this->assertDatabaseMissing('weddings', ['id' => $wedding->id]);
            expect($rows)->toHaveCount(0);
        }
        if (in_array($scenario, ['create-create', 'create-reschedule', 'reschedule-reschedule'], true)) {
            expect($rows)->toHaveCount($second === null ? 1 : 2);
        }
        if ($scenario === 'recurrence-create') {
            expect($rows)->toHaveCount(3);
            expect(RecurrenceGroup::query()->where('wedding_id', $wedding->id)->count())->toBe(1);
        }
        if (in_array($scenario, ['group-first', 'update-first-group', 'group-delete-first-create', 'create-first-group-delete'], true)) {
            $this->assertModelMissing($group);
            $this->assertModelMissing($first);
        }
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Appointment::query()->where('wedding_id', $wedding->id)->delete();
        RecurrenceGroup::query()->where('wedding_id', $wedding->id)->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        if ($categoryId !== null) {
            BudgetCategory::query()->whereKey($categoryId)->delete();
        }$wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with(['create-create', 'create-reschedule', 'reschedule-reschedule', 'recurrence-create', 'cancel-first', 'create-first-cancel', 'delete-first', 'create-first-delete', 'group-first', 'update-first-group', 'detach-first-vendor', 'vendor-first', 'account-first', 'write-first-account', 'revoked', 'nested-revoked', 'nested-granted', 'cancelled', 'latest', 'group-delete-first-create', 'create-first-group-delete', 'standalone-recurrence', 'recurrence-first-account']);

test('independent different Wedding writer commits while another Wedding remains locked', function () {
    DB::rollBack();
    [$user,$wedding] = appointmentContext();
    [$other,$foreign] = appointmentContext();
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = appointmentWorker('create', $other, $foreign, 0, appointmentInput(), false);
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        expect($process->getOutput())->toContain('RESULT:success');
        app(CreateAppointment::class)->handle($user, $wedding, appointmentInput());
        DB::commit();
        $this->assertDatabaseCount('appointments', 2);
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Appointment::query()->whereIn('wedding_id', [$wedding->id, $foreign->id])->delete();
        WeddingMember::query()->whereIn('wedding_id', [$wedding->id, $foreign->id])->delete();
        $wedding->forceDelete();
        $foreign->forceDelete();
        $user->delete();
        $other->delete();
        DB::beginTransaction();
    }
});

test('nested group deletion after Vendor subset lock wait deletes the current survivor set', function () {
    DB::rollBack();
    [$user,$wedding] = appointmentContext();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $categoryId = $vendor->budget_category_id;
    $first = Appointment::factory()->inGroup($group, 1)->for($vendor)->create();
    $second = Appointment::factory()->inGroup($group, 2)->create(['appointment_date' => '2027-01-16']);
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = appointmentWorker('nested-group-delete', $user, $wedding, $group->id, []);
        app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]);
        DB::commit();
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        expect($process->getOutput())->toContain('RESULT:success');
        $this->assertModelMissing($group);
        $this->assertModelMissing($first);
        $this->assertModelMissing($second);
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Appointment::query()->where('wedding_id', $wedding->id)->delete();
        RecurrenceGroup::query()->where('wedding_id', $wedding->id)->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        BudgetCategory::query()->whereKey($categoryId)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
});
