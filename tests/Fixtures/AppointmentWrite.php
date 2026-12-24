<?php

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\DeleteAppointment;
use App\Actions\Appointments\DeleteRecurrenceGroup;
use App\Actions\Appointments\UpdateAppointment;
use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$case = new class('appointmentConcurrencyWorker') extends TestCase {};
$case->createApplication();
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
echo 'CONNECTION:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
$user = User::query()->findOrFail((int) $argv[2]);
$wedding = Wedding::query()->findOrFail((int) $argv[3]);
$id = (int) $argv[4];
$data = json_decode(base64_decode($argv[5], true), true, 512, JSON_THROW_ON_ERROR);
DB::connection()->beforeExecuting(function (string $sql): void {
    if (str_contains(strtolower($sql), '`weddings`') && str_contains(strtolower($sql), 'for update')) {
        echo "ATTEMPT\n";
        flush();
    }
});
try {
    match ($argv[1]) {
        'create' => app(CreateAppointment::class)->handle($user, $wedding, $data),
        'nested-create' => DB::transaction(function () use ($user, $wedding, $data): void {
            WeddingMember::query()->where('user_id', $user->id)->first();
            app(CreateAppointment::class)->handle($user, $wedding, $data);
        }),
        'update' => app(UpdateAppointment::class)->handle($user, Appointment::query()->findOrFail($id), $data),
        'cancel' => app(CancelAppointment::class)->handle($user, Appointment::query()->findOrFail($id)),
        'delete' => app(DeleteAppointment::class)->handle($user, Appointment::query()->findOrFail($id)),
        'nested-group-delete' => DB::transaction(function () use ($user, $id): void {
            Appointment::query()->where('recurrence_group_id', $id)->count();
            app(DeleteRecurrenceGroup::class)->handle($user, RecurrenceGroup::query()->findOrFail($id));
        }),
        'group-delete' => app(DeleteRecurrenceGroup::class)->handle($user, RecurrenceGroup::query()->findOrFail($id)),
        'vendor-delete' => app(DeleteWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), ['confirmed' => true]),
        'account-delete' => app(PermanentlyDeleteAccount::class)->handle($user),
    };
    echo "RESULT:success\n";
} catch (ValidationException $exception) {
    echo 'RESULT:validation:'.implode(',', array_keys($exception->errors()))."\n";
} catch (AuthorizationException) {
    echo "RESULT:forbidden\n";
} catch (ModelNotFoundException) {
    echo "RESULT:missing\n";
} catch (QueryException $exception) {
    echo 'RESULT:database-error:'.($exception->errorInfo[0] ?? $exception->getCode()).':'.($exception->errorInfo[1] ?? 0)."\n";
    exit(1);
} catch (Throwable $exception) {
    echo 'RESULT:error:'.get_class($exception)."\n";
    exit(1);
}
