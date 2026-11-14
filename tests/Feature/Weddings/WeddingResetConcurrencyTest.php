<?php

use App\Actions\Weddings\DeleteWeddingCycleData;
use App\Actions\Weddings\ResetWedding;
use App\Models\Guest;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Fixtures/WeddingWriterFixture.php';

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
