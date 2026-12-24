<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\Guests\BulkRemoveGuests;
use App\Actions\Guests\ChangeGuestRsvp;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Guests\ProcessGuestRemovalDelivery;
use App\Actions\Guests\ReconfirmGuestRsvp;
use App\Actions\Guests\SubmitGuestRsvp;
use App\Actions\Guests\UpdateGuestRsvpSettings;
use App\Actions\Guests\VerifyGuestPhone;
use App\Actions\Weddings\StaleWeddingCycle;
use App\Actions\Weddings\UpdateWedding;
use App\Models\Guest;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$case = new class('guestRsvpConcurrencyWorker') extends TestCase {};
$case->createApplication();
if (DB::selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level !== 'REPEATABLE-READ') {
    throw new LogicException('Guest RSVP concurrency evidence requires the reviewed MySQL repeatable-read isolation.');
}
Carbon::setTestNow('2026-10-23 10:00:00 UTC');
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
echo 'CONNECTION:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
$wedding = Wedding::query()->findOrFail((int) $argv[2]);
$data = json_decode(base64_decode($argv[3], true), true, 512, JSON_THROW_ON_ERROR);
DB::connection()->beforeExecuting(function (string $sql): void {
    if (str_contains(strtolower($sql), 'for update') && (str_contains($sql, '`weddings`') || str_contains($sql, '`users`'))) {
        echo "ATTEMPT\n";
        flush();
    }
});
try {
    if ($argv[1] === 'test-cycle-transition') {
        $name = DB::transaction(function () use ($wedding): string {
            $locked = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            $budget = $locked->budgets()->lockForUpdate()->sole();
            DB::table('weddings')->where('id', $locked->id)->update(['planning_cycle_version' => '2']);

            return $budget->name;
        });
        echo "RESULT:cycle:$name\n";

        exit(0);
    }

    if ($argv[1] === 'budget-update') {
        $request = Request::create(route('weddings.budgets.update', [$wedding, $data['budget']]), 'PATCH', [
            'expected_cycle' => '1',
            'name' => 'Committed budget update',
        ], server: ['HTTP_ACCEPT' => 'application/json']);
        auth()->setUser(User::findOrFail($data['owner']));
        $response = app(Kernel::class)->handle($request);
        echo 'RESULT:http:'.$response->getStatusCode()."\n";

        exit(0);
    }

    if ($argv[1] === 'bulk-remove') {
        $result = app(BulkRemoveGuests::class)->handle(User::findOrFail($data['owner']), $wedding, $data['input']);
        echo 'RESULT:bulk:'.$result['removed'].':'.$result['already_removed']."\n";

        exit(0);
    }

    match ($argv[1]) {
        'settings' => app(UpdateGuestRsvpSettings::class)->handle(User::findOrFail($data['owner']), $wedding, $data['settings']),
        'moderate' => app(ManageGuestModeration::class)->handle(User::findOrFail($data['owner']), $wedding, Guest::findOrFail($data['guest']), $data['moderation'], $data['reason'] ?? null),
        'reconfirm' => app(ReconfirmGuestRsvp::class)->handle($wedding, $data['token'], $data['challenge'], $data['proof'], 'guest-session', $data['operation'], $data['input'], '1'),
        'delivery' => app(ProcessGuestRemovalDelivery::class)->handle($data['intent']),

        'submit' => app(SubmitGuestRsvp::class)->handle($wedding, $data['token'], $data['challenge'], $data['proof'], 'guest-session', $data['operation'], $data['input'], '1'),
        'nested-submit' => DB::transaction(function () use ($wedding, $data): void {
            DB::table('guests')->where('wedding_id', $wedding->id)->get();
            DB::table('rsvps')->get();
            app(SubmitGuestRsvp::class)->handle($wedding, $data['token'], $data['challenge'], $data['proof'], 'guest-session', $data['operation'], $data['input'], '1');
        }),
        'change' => app(ChangeGuestRsvp::class)->handle($wedding, $data['token'], $data['challenge'], $data['proof'], 'guest-session', $data['operation'], $data['input'], '1'),
        'verify' => app(VerifyGuestPhone::class)->handle($wedding, $data['token'], $data['challenge'], 'guest-session', 'initial', '012345', '1'),
        'rotate' => app(ManageGuestInvitation::class)->handle(User::query()->findOrFail($data['owner']), $wedding, 'regenerate', 1),
        'date' => app(UpdateWedding::class)->handle(User::query()->findOrFail($data['owner']), $wedding, $data['dates']),
        'offset' => app(UpdateGuestRsvpSettings::class)->handle(User::query()->findOrFail($data['owner']), $wedding, [
            'max_pax_per_rsvp' => $wedding->rsvp_max_pax,
            'capacity' => $wedding->rsvp_capacity_enabled ? (int) $wedding->rsvp_capacity : 0,
            'rsvp_deadline_days_before' => 365,
            'expected_cycle' => $wedding->planning_cycle_version,
        ]),
        'cleanup' => DB::transaction(function () use ($data): void {
            $owner = User::query()->lockForUpdate()->findOrFail($data['owner']);
            $owner->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now('UTC')->subDays(31)])->saveOrFail();
            app(PermanentlyDeleteAccount::class)->handle($owner);
        }),
    };
    echo "RESULT:success\n";
} catch (StaleWeddingCycle) {
    echo "RESULT:stale\n";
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
