<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\Weddings\DeleteWeddingCycleData;
use App\Actions\Weddings\ResetWedding;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Checklist;
use App\Models\Guest;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Fixtures/WeddingWriterFixture.php';

test('reset rolls back failed attempts and respects the transaction retry budget', function (int $failures) {
    WeddingWriterFixture::open();
    try {
        [$owner, $wedding, $invitation] = WeddingWriterFixture::scenario();
        [, $otherWedding, $otherInvitation] = WeddingWriterFixture::scenario();
        $guest = Guest::factory()->for($wedding)->create();
        $before = $wedding->fresh()->getRawOriginal();
        $foreignBefore = $otherWedding->fresh()->getRawOriginal();
        $foreignInvitationBefore = $otherInvitation->fresh()->getRawOriginal();
        $pendingBefore = $invitation->fresh()->getRawOriginal();
        $cleanup = app(DeleteWeddingCycleData::class);
        $attempts = 0;
        $this->mock(DeleteWeddingCycleData::class, function ($mock) use ($cleanup, $guest, $failures, &$attempts): void {
            $mock->shouldReceive('handle')->times($failures === 3 ? 3 : $failures + 1)
                ->andReturnUsing(function (Wedding $locked) use ($cleanup, $guest, $failures, &$attempts): void {
                    Guest::query()->findOrFail($guest->id);
                    $cleanup->handle($locked);
                    if (++$attempts <= $failures) {
                        throw new RuntimeException('Deadlock found when trying to get lock; try restarting transaction');
                    }
                });
        });
        $reset = app(ResetWedding::class);
        if ($failures === 3) {
            expect(fn () => $reset->handle($owner, $wedding, '1'))->toThrow(RuntimeException::class, 'Deadlock found');
            expect($attempts)->toBe(3);
            expect($wedding->fresh()->getRawOriginal())->toBe($before);
            expect($invitation->fresh()->getRawOriginal())->toBe($pendingBefore);
            $this->assertModelExists($guest);
            expect(DB::transactionLevel())->toBe(0);
            app()->instance(DeleteWeddingCycleData::class, $cleanup);
            $reset = app(ResetWedding::class);
            expect($reset->handle($owner, $wedding, '1'))->toBe(['outcome' => 'reset']);
        } else {
            expect($reset->handle($owner, $wedding, '1'))->toBe(['outcome' => 'reset']);
            expect($attempts)->toBe(2);
        }
        expect($wedding->fresh()->planning_cycle_version)->toBe('2');
        $this->assertModelMissing($guest);
        expect($otherWedding->fresh()->getRawOriginal())->toBe($foreignBefore);
        expect($otherInvitation->fresh()->getRawOriginal())->toBe($foreignInvitationBefore);
    } finally {
        WeddingWriterFixture::close();
    }
})->with(['retry succeeds' => 1, 'retry exhausted' => 3]);

test('Reset cleanup committed first rejects the blocked redemption without creating a member', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        // Committed synthetic fixture: one Wedding with an Owner and a Member client.
        [$owner, $wedding, $invitation, $token, $member] = WeddingWriterFixture::scenario();

        // The owner's Reset-side transaction holds the root, the invitation row
        // and the Member account rows while the reader redemption is in flight.
        DB::transaction(function () use ($owner, $wedding, $invitation, $token, $member, &$worker): void {
            $lockedOwner = User::query()->lockForUpdate()->findOrFail($owner->id);
            $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            WeddingInvitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            $worker = weddingWriterChild('redeem', $wedding, ['member' => $member->id, 'token' => $token, 'expected_cycle' => '1']);
            [$output, $errorOutput] = weddingWriterWait($worker);
            // The Reset side wins the serialization and cleans the cycle graph.
            app(DeleteWeddingCycleData::class)->handle($lockedWedding);
        }, 3);
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:validation:code');
        expect(WeddingMember::query()->where('user_id', $member->id)->where('wedding_id', $wedding->id)->exists())->toBeFalse();
        expect(WeddingInvitation::query()->find($invitation->id)->revoked_at)->not->toBeNull();
        // The Owner membership and the root itself survive Reset.
        expect(DB::table('wedding_members')->where('wedding_id', $wedding->id)->where('role', 'owner')->sole()->user_id)->toBe($owner->id);
        expect(DB::table('weddings')->where('id', $wedding->id)->exists())->toBeTrue();
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('Reset cleanup committed first rejects the blocked revocation without corrupting the invitation', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding, $invitation, $token, $member] = WeddingWriterFixture::scenario();

        DB::transaction(function () use ($wedding, $invitation, &$worker): void {
            $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);

            $worker = weddingWriterChild('revoke-invitation', $wedding, ['invitation' => $invitation->id, 'expected_cycle' => '1']);
            [$output, $errorOutput] = weddingWriterWait($worker);
            // The cleanup side wins the serialization and revokes the pending invitation itself.
            app(DeleteWeddingCycleData::class)->handle($lockedWedding);
        }, 3);
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:validation:invitation');
        expect(WeddingInvitation::query()->find($invitation->id)->revoked_at)->not->toBeNull();
        expect(WeddingMember::query()->where('user_id', $member->id)->where('wedding_id', $wedding->id)->exists())->toBeFalse();
        expect(DB::table('wedding_members')->where('wedding_id', $wedding->id)->where('role', 'owner')->sole()->user_id)->toBe($owner->id);
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('Reset cleanup committed first rejects the blocked member leave without corrupting membership state', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding, $invitation, $token, $member] = WeddingWriterFixture::scenario();
        WeddingMember::factory()->for($member)->for($wedding)->create();

        DB::transaction(function () use ($wedding, $member, &$worker): void {
            $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            WeddingMember::query()->where('user_id', $member->id)->where('wedding_id', $wedding->id)->lockForUpdate()->firstOrFail();

            $worker = weddingWriterChild('leave-wedding', $wedding, ['member' => $member->id, 'expected_cycle' => '1']);
            [$output, $errorOutput] = weddingWriterWait($worker);
            // The cleanup side wins the serialization and removes the member-level access itself.
            app(DeleteWeddingCycleData::class)->handle($lockedWedding);
        }, 3);
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:missing');
        expect(WeddingMember::query()->where('user_id', $member->id)->where('wedding_id', $wedding->id)->exists())->toBeFalse();
        expect(DB::table('wedding_members')->where('wedding_id', $wedding->id)->where('role', 'owner')->sole()->user_id)->toBe($owner->id);
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('redemption committed first then cleanup removes the member and preserves the invitation receipt', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding, $invitation, $token, $member] = WeddingWriterFixture::scenario();

        $worker = weddingWriterChild('redeem', $wedding, ['member' => $member->id, 'token' => $token, 'expected_cycle' => '1']);
        $worker->start(function (string $type, string $chunk): void {});
        $worker->wait();
        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:success');
        $acceptedAt = WeddingInvitation::query()->findOrFail($invitation->id)->accepted_at;
        expect($acceptedAt)->not->toBeNull();
        expect(WeddingMember::query()->where('user_id', $member->id)->where('wedding_id', $wedding->id)->exists())->toBeTrue();

        $transaction = DB::transaction(function () use ($wedding) {
            $locked = Wedding::withTrashed()->whereKey($wedding->id)->lockForUpdate()->firstOrFail();
            app(DeleteWeddingCycleData::class)->handle($locked);

            return true;
        }, 3);
        expect($transaction)->toBeTrue();

        expect(WeddingMember::query()->where('user_id', $member->id)->where('wedding_id', $wedding->id)->exists())->toBeFalse();
        expect(WeddingInvitation::query()->find($invitation->id)->accepted_at->format('Y-m-d H:i:s'))->toBe($acceptedAt->format('Y-m-d H:i:s'));
        expect(DB::table('wedding_members')->where('wedding_id', $wedding->id)->where('role', 'owner')->sole()->user_id)->toBe($owner->id);
        expect(DB::table('weddings')->where('id', $wedding->id)->exists())->toBeTrue();
        // Replay from the old receipt is rejected.
        $replay = weddingWriterChild('redeem', $wedding, ['member' => $member->id, 'token' => $token, 'expected_cycle' => '1']);
        $replay->start(function (string $type, string $chunk): void {});
        $replay->wait();
        $this->assertSame(0, $replay->getExitCode(), $replay->getOutput().$replay->getErrorOutput());
        expect($replay->getOutput())->toContain('RESULT:validation:code');
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('Reset committed first reconciles the blocked same-version reset without reusing capacity or mutating', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding, $invitation] = WeddingWriterFixture::scenario();
        $guest = Guest::factory()->verified('+62813000111')->for($wedding)->create(['name' => 'Reset Race Guest']);

        // The test-side transaction holds the User and Wedding root locks while
        // the independent Reset worker waits on them.
        DB::transaction(function () use ($owner, $wedding, &$worker): void {
            $lockedOwner = User::query()->lockForUpdate()->findOrFail($owner->id);
            $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);

            $worker = weddingWriterChild('reset-wedding', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1']);
            [$output, $errorOutput] = weddingWriterWait($worker);
            $this->assertStringContainsString('ATTEMPT', $output.$errorOutput);

            app(ResetWedding::class)->handle($lockedOwner, $lockedWedding, '1');
        }, 3);
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:replay');
        expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
        expect(DB::table('weddings')->where('id', $wedding->id)->value('onboarding_status'))->toBe('incomplete');
        expect(WeddingInvitation::query()->find($invitation->id)->revoked_at)->not->toBeNull();
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('reset committed first rejects a blocked checklist writer without creating the row', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding] = WeddingWriterFixture::scenario();

        DB::transaction(function () use ($owner, $wedding, &$worker): void {
            User::query()->lockForUpdate()->findOrFail($owner->id);
            $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);

            $worker = weddingWriterChild('checklist-create', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1']);
            weddingWriterWait($worker);

            app(ResetWedding::class)->handle($owner->fresh(), $lockedWedding, '1');
        }, 3);
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:stale');
        expect(Checklist::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('a checklist writer committed first is included in the subsequent reset cleanup', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding] = WeddingWriterFixture::scenario();

        $worker = weddingWriterChild('checklist-create', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1']);
        $worker->start(function (string $type, string $chunk): void {});
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:success');
        expect(Checklist::query()->where('wedding_id', $wedding->id)->count())->toBe(1);

        $locked = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        app(ResetWedding::class)->handle($owner->fresh(), $locked, '1');

        expect(Checklist::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('reset committed first rejects a blocked budget writer without creating the row', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding] = WeddingWriterFixture::scenario();
        $category = BudgetCategory::factory()->for($wedding)->create(['name' => 'Race Category']);

        DB::transaction(function () use ($owner, $wedding, $category, &$worker): void {
            User::query()->lockForUpdate()->findOrFail($owner->id);
            $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);

            $worker = weddingWriterChild('budget-create', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1', 'budget_category_id' => $category->id]);
            weddingWriterWait($worker);

            app(ResetWedding::class)->handle($owner->fresh(), $lockedWedding, '1');
        }, 3);
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:stale');
        expect(Budget::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('a budget writer committed first is included in the subsequent reset cleanup', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding] = WeddingWriterFixture::scenario();
        $category = BudgetCategory::factory()->for($wedding)->create(['name' => 'Race Category']);

        $worker = weddingWriterChild('budget-create', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1', 'budget_category_id' => $category->id]);
        $worker->start(function (string $type, string $chunk): void {});
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:success');
        expect(Budget::query()->where('wedding_id', $wedding->id)->count())->toBe(1);

        $locked = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        app(ResetWedding::class)->handle($owner->fresh(), $locked, '1');

        expect(Budget::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('account deletion committed first rejects the waiting reset without recreating state', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding, , , $member] = WeddingWriterFixture::scenario();
        // Deactivation must be backdated past the reactivation window for permanent deletion.
        $owner->forceFill(['account_status' => 'deactivated', 'deactivated_at' => '2026-08-01 00:00:00'])->saveOrFail();

        // Account-cleanup side holds the User and the Wedding root while the
        // independent Reset worker waits on them.
        DB::transaction(function () use ($owner, $wedding, &$worker): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($owner->id);
            Wedding::query()->lockForUpdate()->findOrFail($wedding->id);

            $worker = weddingWriterChild('reset-wedding', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1']);
            weddingWriterWait($worker);

            // The account-deletion contract is preserved: it deletes the owned Wedding too.
            app(PermanentlyDeleteAccount::class)->handle($lockedUser);
        }, 3);
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:missing');
        expect(DB::table('weddings')->where('id', $wedding->id)->exists())->toBeFalse();
        expect(DB::table('users')->where('id', $owner->id)->exists())->toBeFalse();
        // The Member account is untouched by the Owner's account deletion.
        expect(DB::table('users')->where('id', $member->id)->exists())->toBeTrue();
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('reset committed first leaves the waiting account deletion to complete without a partial state', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding, , , $member] = WeddingWriterFixture::scenario();

        // The Reset side holds the root while the independent account-deletion worker waits.
        // The account is backdated into permanent-deletion eligibility in the same
        // transaction, after the Reset transition commits its authorization.
        DB::transaction(function () use ($owner, $wedding, &$worker): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($owner->id);
            $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);

            $worker = weddingWriterChild('account-delete', $wedding, ['actor' => $owner->id]);
            weddingWriterWait($worker);

            app(ResetWedding::class)->handle($lockedUser, $lockedWedding, '1');

            $lockedUser->forceFill(['account_status' => 'deactivated', 'deactivated_at' => '2026-08-01 00:00:00'])->saveOrFail();
        }, 3);
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:success');
        // Post-reset the Owner membership survived the Reset; the account deletion
        // contract then deletes the owned (reset) Wedding and the account.
        expect(DB::table('weddings')->where('id', $wedding->id)->exists())->toBeFalse();
        expect(DB::table('users')->where('id', $owner->id)->exists())->toBeFalse();
        expect(DB::table('users')->where('id', $member->id)->exists())->toBeTrue();
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('Reset worker committed first leaves the retry as an informational replay without any mutation', function () {
    WeddingWriterFixture::open();
    $worker = null;
    try {
        [$owner, $wedding, $invitation] = WeddingWriterFixture::scenario();
        Guest::factory()->verified('+62813000222')->for($wedding)->create(['name' => 'Reset Worker Race Guest']);

        $worker = weddingWriterChild('reset-wedding', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1']);
        $worker->start(function (string $type, string $chunk): void {});
        $worker->wait();

        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        expect($worker->getOutput())->toContain('RESULT:reset');
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
        expect(DB::table('weddings')->where('id', $wedding->id)->value('onboarding_status'))->toBe('incomplete');
        expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
        expect(WeddingInvitation::query()->find($invitation->id)->revoked_at)->not->toBeNull();

        // The lost-response retry from the same epoch is a replay; no rows change hands.
        $postResetGuest = Guest::factory()->verified('+62813000333')->for($wedding)->create(['name' => 'New Cycle After Worker Reset']);
        $retry = app(ResetWedding::class)->handle($owner->fresh(), $wedding->fresh(), '1');
        expect($retry['outcome'])->toBe('replay');
        expect(Guest::query()->find($postResetGuest->id))->not->toBeNull();
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
    } finally {
        $worker?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

function adversarialWeightRows(int $rows): void
{
    // Uncommitted INSERT weight so InnoDB selects the unmodified Reset transaction as the deadlock victim.
    // The rows never persist because each adversarial transaction is rolled back.
    for ($index = 0; $index < $rows; $index++) {
        $suffix = str_pad((string) $index, 2, '0', STR_PAD_LEFT);
        DB::table('guest_otp_request_reservations')->insert([
            'wedding_key' => str_pad(bin2hex(random_bytes(24)), 64, 'a'),
            'phone_key' => str_pad('p'.$suffix, 64, 'a'),
            'ip_key' => str_pad('i'.$suffix, 64, 'b'),
            'reserved_at' => now(),
        ]);
    }
}

function waitForBarrierFile(string $path, float $timeoutSeconds): bool
{
    $deadline = hrtime(true) + (int) ($timeoutSeconds * 1_000_000_000);
    while (! file_exists($path)) {
        if (hrtime(true) > $deadline) {
            return false;
        }
        usleep(10_000);
    }

    return true;
}

function removeBarrierDir(string $path): void
{
    foreach (glob(rtrim($path, '/\\').'/*') ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    if (is_dir($path)) {
        rmdir($path);
    }
}

test('a real innodb deadlock aborts the reset attempt and the retry commits exactly one epoch bump', function () {
    WeddingWriterFixture::open();
    $child = null;
    try {
        [$owner, $wedding, $invitation] = WeddingWriterFixture::scenario();
        $guest = Guest::factory()->verified('+62813000555')->for($wedding)->create(['name' => 'Deadlock Race Guest']);
        [, $otherWedding, $otherInvitation] = WeddingWriterFixture::scenario();
        $foreignBefore = $otherWedding->fresh()->getRawOriginal();
        $foreignInvitationBefore = $otherInvitation->fresh()->getRawOriginal();
        $reservationsBefore = DB::table('guest_otp_request_reservations')->count();
        expect((int) DB::selectOne('SELECT @@innodb_deadlock_detect AS v')->v)->toBe(1, 'InnoDB deadlock detection must be enabled for this harness');

        // Adversarial transaction: locks the Wedding root first, then takes INSERT weight so
        // InnoDB selects the weightless Reset transaction as the deadlock victim.
        DB::beginTransaction();
        Wedding::query()->whereKey($wedding->id)->lockForUpdate()->firstOrFail();
        adversarialWeightRows(3);

        $child = weddingWriterChild('reset-wedding', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1']);
        $output = '';
        $child->start(static function (string $type, string $chunk) use (&$output): void {
            $output .= $chunk;
        });

        $waiting = 0;
        $deadline = hrtime(true) + 12_000_000_000;
        while (hrtime(true) < $deadline) {
            if (! $child->isRunning()) {
                break;
            }
            if (preg_match('/CONNECTION:(\d+)/', $output, $matches) === 1) {
                $waiting = (int) DB::selectOne('SELECT COUNT(*) AS waiting FROM performance_schema.data_lock_waits AS w JOIN performance_schema.threads AS t ON t.THREAD_ID = w.REQUESTING_THREAD_ID WHERE t.PROCESSLIST_ID = ?', [(int) $matches[1]])->waiting;
                if ($waiting > 0) {
                    break;
                }
            }
            usleep(10_000);
        }
        expect($waiting)->toBeGreaterThan(0, 'Reset worker did not reach the Wedding root lock wait: '.$output);

        // Requesting the actor users lock closes the circular wait. The adversarial transaction
        // survives: its request is granted after the lighter Reset-side transaction is rolled back.
        try {
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
        } catch (QueryException $exception) {
            expect($exception->errorInfo[0] ?? null)->toBe('40001');
            $this->fail('adversarial transaction was chosen as the deadlock victim; Reset-side deadlock recovery was not proven');
        }
        DB::rollBack();

        $child->wait();
        $this->assertSame(0, $child->getExitCode(), $child->getOutput().$child->getErrorOutput());
        expect($child->getOutput())->toContain('RESULT:reset');
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
        expect(DB::table('weddings')->where('id', $wedding->id)->value('onboarding_status'))->toBe('incomplete');
        expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
        expect(WeddingInvitation::query()->findOrFail($invitation->id)->revoked_at)->not->toBeNull();
        expect(DB::table('guest_otp_request_reservations')->count())->toBe($reservationsBefore);
        expect($otherWedding->fresh()->getRawOriginal())->toBe($foreignBefore);
        expect($otherInvitation->fresh()->getRawOriginal())->toBe($foreignInvitationBefore);
        expect(DB::transactionLevel())->toBe(0);
    } finally {
        try {
            $child?->stop(5);
        } catch (Throwable) {
            // Process already exited.
        }
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingWriterFixture::close();
    }
});

test('real mysql deadlocks on every reset attempt exhaust the retry budget without committing partial state', function () {
    WeddingWriterFixture::open();
    $barrierDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wedding-reset-deadlock-'.bin2hex(random_bytes(6));
    mkdir($barrierDir, 0700, true);
    $child = null;
    try {
        [$owner, $wedding, $invitation] = WeddingWriterFixture::scenario();
        $guest = Guest::factory()->verified('+62813000666')->for($wedding)->create(['name' => 'Deadlock Budget Guest']);
        [, $otherWedding, $otherInvitation] = WeddingWriterFixture::scenario();
        $foreignBefore = $otherWedding->fresh()->getRawOriginal();
        $foreignInvitationBefore = $otherInvitation->fresh()->getRawOriginal();
        $rootBefore = $wedding->fresh()->getRawOriginal();
        $pendingBefore = $invitation->fresh()->getRawOriginal();
        $reservationsBefore = DB::table('guest_otp_request_reservations')->count();
        expect((int) DB::selectOne('SELECT @@innodb_deadlock_detect AS v')->v)->toBe(1, 'InnoDB deadlock detection must be enabled for this harness');

        $child = weddingWriterChild('reset-wedding', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1'], $barrierDir);
        $barrierEvidence = [];
        $output = '';
        $child->start(static function (string $type, string $chunk) use (&$output): void {
            $output .= $chunk;
        });

        foreach ([1, 2, 3] as $attempt) {
            // One adversarial transaction per configured Reset attempt. The child parks in its
            // users lock barrier until this transaction holds the Wedding root, then blocks on root.
            DB::beginTransaction();
            Wedding::query()->whereKey($wedding->id)->lockForUpdate()->firstOrFail();
            adversarialWeightRows(3);
            file_put_contents($barrierDir.'/go-'.$attempt, (string) getmypid());

            if (! waitForBarrierFile($barrierDir.'/got-users-'.$attempt, 12.0)) {
                throw new RuntimeException('Reset worker did not pass its attempt '.$attempt.' users lock in time: '.$output);
            }
            $barrierProgress = (string) file_get_contents($barrierDir.'/got-users-'.$attempt);
            expect(ctype_digit(trim($barrierProgress)))->toBeTrue();
            expect((int) trim($barrierProgress))->toBeGreaterThan(0);
            $barrierEvidence[$attempt] = (int) trim($barrierProgress);

            // The child now holds the actor users lock and waits on the Wedding root we hold.
            // Requesting the users lock closes the circular wait; InnoDB aborts the lighter Reset-side transaction.
            try {
                User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
                $victim = 'child';
            } catch (QueryException $exception) {
                expect($exception->errorInfo[0] ?? null)->toBe('40001');
                $victim = 'adversary';
            }
            expect($victim)->toBe('child', 'attempt '.$attempt.': adversarial transaction was chosen as the deadlock victim; Reset-side retry exhaustion was not proven');
            DB::rollBack();
        }

        $child->wait();
        $this->assertSame(1, $child->getExitCode(), $child->getOutput().$child->getErrorOutput());
        expect($child->getOutput())->toContain('RESULT:database-error:40001:1213');
        expect($child->getOutput())->not->toContain('RESULT:error:');
        expect($child->getOutput())->not->toContain('RESULT:reset');
        // Two users/root lock attempts per cycle boundary: users barrier + root block, per attempt.
        expect(substr_count($child->getOutput(), "ATTEMPT\n"))->toBe(6);
        // Every attempt passed its barrier under the same MySQL connection id printed by the worker.
        expect($barrierEvidence)->toHaveCount(3);
        expect(array_unique($barrierEvidence))->toHaveCount(1);
        expect($child->getOutput())->toContain('CONNECTION:'.$barrierEvidence[1]);
        expect(DB::transactionLevel())->toBe(0);

        // The final request failed safely: full persisted state is untouched.
        expect($wedding->fresh()->getRawOriginal())->toBe($rootBefore);
        expect($invitation->fresh()->getRawOriginal())->toBe($pendingBefore);
        $this->assertModelExists($guest);
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('1');
        expect(DB::table('weddings')->where('id', $wedding->id)->value('onboarding_status'))->toBe('completed');
        expect(DB::table('guest_otp_request_reservations')->count())->toBe($reservationsBefore);
        expect($otherWedding->fresh()->getRawOriginal())->toBe($foreignBefore);
        expect($otherInvitation->fresh()->getRawOriginal())->toBe($foreignInvitationBefore);

        // Once the adversarial contention ends, a legitimate request with the original epoch succeeds once.
        $retry = weddingWriterChild('reset-wedding', $wedding, ['actor' => $owner->id, 'expected_cycle' => '1']);
        $retry->start(static function (string $type, string $chunk): void {});
        $retry->wait();
        $this->assertSame(0, $retry->getExitCode(), $retry->getOutput().$retry->getErrorOutput());
        expect($retry->getOutput())->toContain('RESULT:reset');
        expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
        $this->assertModelMissing($guest);
        expect($otherWedding->fresh()->getRawOriginal())->toBe($foreignBefore);
    } finally {
        try {
            $child?->stop(5);
        } catch (Throwable) {
            // Process already exited.
        }
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        removeBarrierDir($barrierDir);
        WeddingWriterFixture::close();
    }
});
