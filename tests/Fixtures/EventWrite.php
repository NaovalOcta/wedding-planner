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
use App\Actions\Weddings\SyncWeddingLifecycle;
use App\Actions\Weddings\UpdateWedding;
use App\Exceptions\EventConflict;
use App\Exceptions\EventWarningConfirmationRequired;
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$case = new class('eventConcurrencyWorker') extends TestCase {};
$case->createApplication();
$case->travelTo(CarbonImmutable::parse('2027-01-15T05:00:00Z'));
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
echo 'CONNECTION:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
$user = User::findOrFail((int) $argv[2]);
$wedding = Wedding::findOrFail((int) $argv[3]);
$id = (int) $argv[4];
$data = json_decode(base64_decode($argv[5], true), true, 512, JSON_THROW_ON_ERROR);
DB::connection()->beforeExecuting(function (string $sql): void {
    $normalized = strtolower($sql);
    if (str_contains($normalized, '`weddings`') && str_contains($normalized, 'for update')) {
        echo "ATTEMPT:WEDDING\n";
        flush();
    } elseif (str_contains($normalized, '`users`') && str_contains($normalized, 'for update')) {
        echo "ATTEMPT:USER\n";
        flush();
    }
});
try {
    $event = $id === 0 ? null : Event::withTrashed()->find($id);
    match ($argv[1]) {
        'create' => app(CreateEvent::class)->handle($user, $wedding, $data),
        'nested-create' => DB::transaction(function () use ($user, $wedding, $data): void {
            WeddingMember::where('user_id', $user->id)->get();
            app(CreateEvent::class)->handle($user, $wedding, $data);
        }),
        'child-create' => app(CreateRundownItem::class)->handle($user, $wedding, $event, $data),
        'child-delete' => app(DeleteRundownItem::class)->handle($user, $wedding, $event, RundownItem::findOrFail((int) $data['child_id']), $data),
        'update' => app(UpdateEvent::class)->handle($user, $wedding, $event, $data),
        'delete' => app(DeleteEvent::class)->handle($user, $wedding, $event, $data),
        'reschedule' => app(RescheduleEvent::class)->handle($user, $wedding, $event, $data),
        'cancel' => app(CancelEvent::class)->handle($user, $wedding, $event, $data),
        'restore' => app(RestoreEvent::class)->handle($user, $wedding, $event, $data),
        'sync' => app(SyncEventLifecycle::class)->handle(),
        'account-delete' => app(PermanentlyDeleteAccount::class)->handle($user),
        'wedding-update' => app(UpdateWedding::class)->handle($user, $wedding, $data),
        'wedding-sync' => app(SyncWeddingLifecycle::class)->handle('2027-01-15'),
        'parent-state' => DB::transaction(function () use ($wedding, $data): void {
            Wedding::query()->lockForUpdate()->findOrFail($wedding->id)->update($data);
        }),
    };
    echo "RESULT:success\n";
} catch (EventConflict) {
    echo "RESULT:conflict\n";
} catch (EventWarningConfirmationRequired) {
    echo "RESULT:confirmation\n";
} catch (AuthorizationException) {
    echo "RESULT:forbidden\n";
} catch (ModelNotFoundException) {
    echo "RESULT:missing\n";
} catch (ValidationException $exception) {
    echo 'RESULT:validation:'.implode(',', array_keys($exception->errors()))."\n";
} catch (Throwable $exception) {
    echo 'RESULT:error:'.get_class($exception).' '.$exception->getMessage()."\n";
    exit(1);
}
