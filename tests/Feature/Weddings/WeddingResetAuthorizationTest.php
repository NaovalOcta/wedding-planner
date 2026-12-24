<?php

use App\Actions\Weddings\AuthorizeWeddingReset;
use App\Actions\Weddings\ClassifyWeddingReset;
use App\Actions\Weddings\PrepareWeddingReset;
use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Actions\Weddings\ResetWedding;
use App\Actions\Weddings\StaleWeddingCycle;
use App\Http\Controllers\WeddingResetController;
use App\Http\Requests\Weddings\ResetWeddingRequest;
use App\Models\Guest;
use App\Models\PhoneVerificationChallenge;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

test('wedding planning cycle defaults to one and preserves unsigned bigint values as strings', function () {
    $wedding = Wedding::factory()->create();
    expect($wedding->fresh()->planning_cycle_version)->toBe('1');

    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '18446744073709551615']);
    expect($wedding->fresh()->planning_cycle_version)->toBe('18446744073709551615');
});

test('cycle guard rejects stale versions under a transaction', function () {
    $class = RequireCurrentWeddingCycle::class;
    expect(class_exists($class))->toBeTrue();
    $wedding = Wedding::factory()->create();
    $guard = app($class);
    DB::transaction(function () use ($wedding, $guard): void {
        $locked = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $guard->handle($locked, '1');
        expect(fn () => $guard->handle($locked, '2'))->toThrow(ConflictHttpException::class);
    });
});

test('reset policy permits only an eligible current owner of a noncancelled wedding', function () {
    $policy = app(WeddingPolicy::class);
    expect(method_exists($policy, 'reset'))->toBeTrue();
    $wedding = Wedding::factory()->create();
    $owner = User::factory()->create();
    $member = User::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    expect($policy->reset($owner, $wedding))->toBeTrue()
        ->and($policy->reset($member, $wedding))->toBeFalse()
        ->and($policy->reset(User::factory()->create(), $wedding))->toBeFalse();
    $owner->email_verified_at = null;
    expect($policy->reset($owner, $wedding))->toBeFalse();
    $owner->email_verified_at = now();
    $wedding->status = 'Cancelled';
    expect($policy->reset($owner, $wedding))->toBeFalse();
    $wedding->status = 'Planning';
    $wedding->delete();
    expect($policy->reset($owner, $wedding))->toBeFalse();
});

test('reset authority rechecks current owner membership while locking the wedding', function () {
    $class = AuthorizeWeddingReset::class;
    expect(class_exists($class))->toBeTrue();
    $wedding = Wedding::factory()->create();
    $owner = User::factory()->create();
    $membership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    DB::transaction(function () use ($class, $owner, $wedding, $membership): void {
        expect(app($class)->handle($owner, $wedding)->id)->toBe($wedding->id);
        $membership->delete();
        expect(fn () => app($class)->handle($owner, $wedding))->toThrow(AuthorizationException::class);
    });
});

test('reset classification permits only a new completed cycle or adjacent incomplete replay', function () {
    $class = ClassifyWeddingReset::class;
    expect(class_exists($class))->toBeTrue();
    $wedding = Wedding::factory()->make(['onboarding_status' => 'completed']);
    $wedding->forceFill(['planning_cycle_version' => '1']);
    $classify = app($class);
    expect($classify->handle($wedding, '1'))->toBe('new');
    $wedding->forceFill(['planning_cycle_version' => '2', 'onboarding_status' => 'incomplete']);
    expect($classify->handle($wedding, '1'))->toBe('replay');
    $wedding->onboarding_status = 'completed';
    expect(fn () => $classify->handle($wedding, '1'))->toThrow(StaleWeddingCycle::class);
    $wedding->forceFill(['planning_cycle_version' => '18446744073709551615', 'onboarding_status' => 'completed']);
    expect(fn () => $classify->handle($wedding, '18446744073709551615'))->toThrow(StaleWeddingCycle::class);
    $wedding->onboarding_status = 'incomplete';
    expect($classify->handle($wedding, '18446744073709551614'))->toBe('replay');
});

test('reset request requires exact confirmation and canonical unsigned cycle strings', function () {
    $class = ResetWeddingRequest::class;
    expect(class_exists($class))->toBeTrue();
    $rules = (new $class)->rules();
    expect(Validator::make(['confirmation' => 'RESET', 'expected_cycle' => '18446744073709551615'], $rules)->passes())->toBeTrue();
    foreach (['0', '01', '-1', '1.0', '18446744073709551616', 1] as $value) {
        expect(Validator::make(['confirmation' => 'RESET', 'expected_cycle' => $value], $rules)->fails())->toBeTrue();
    }
    expect(Validator::make(['confirmation' => 'reset', 'expected_cycle' => '1'], $rules)->fails())->toBeTrue();
});

test('reset entry is closed and cannot change wedding cycle or data', function () {
    $wedding = Wedding::factory()->create();
    $owner = User::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $this->actingAs($owner)->post('/weddings/'.$wedding->id.'/reset', ['confirmation' => 'RESET', 'expected_cycle' => '1'])->assertNotFound();
    expect($wedding->fresh()->planning_cycle_version)->toBe('1')->and($wedding->fresh()->onboarding_status)->toBe('completed');
});

test('reset classification checks locked owner authority before exposing replay state', function () {
    $class = PrepareWeddingReset::class;
    expect(class_exists($class))->toBeTrue();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete']);
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
    $owner = User::factory()->create();
    $member = User::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    expect(app($class)->handle($owner, $wedding, '1'))->toBe('replay');
    expect(fn () => app($class)->handle($member, $wedding, '1'))->toThrow(AuthorizationException::class);
    expect($wedding->fresh()->planning_cycle_version)->toBe('2');
});

test('isolated reset request rejects normalized or query supplied authority', function () {
    Route::middleware(['web', 'auth', 'verified'])->post('/weddings/{wedding}/reset', function (ResetWeddingRequest $request, Wedding $wedding) {
        return response()->noContent();
    });
    $wedding = Wedding::factory()->create();
    $owner = User::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $url = '/weddings/'.$wedding->id.'/reset';
    $this->actingAs($owner)->postJson($url, ['confirmation' => ' RESET ', 'expected_cycle' => '1'])->assertUnprocessable();
    $this->postJson($url, ['confirmation' => 'RESET', 'expected_cycle' => ' 1 '])->assertUnprocessable();
    $this->postJson($url.'?expected_cycle=1', ['confirmation' => 'RESET'])->assertUnprocessable();
    expect($wedding->fresh()->planning_cycle_version)->toBe('1');
});

test('isolated reset request requires csrf protection', function () {
    Route::middleware(['web', 'auth', 'verified'])->post('/weddings/{wedding}/reset', function (ResetWeddingRequest $request, Wedding $wedding) {
        return response()->noContent();
    });
    $wedding = Wedding::factory()->create();
    $owner = User::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $this->actingAs($owner);
    app()->instance('env', 'local');
    try {
        $this->postJson('/weddings/'.$wedding->id.'/reset', ['confirmation' => 'RESET', 'expected_cycle' => '1'])->assertStatus(419);
    } finally {
        app()->instance('env', 'testing');
    }
    expect($wedding->fresh()->planning_cycle_version)->toBe('1');
});

test('reset classifier rejects nonadjacent, incomplete new and invalid versions without changing state', function () {
    $classify = app(ClassifyWeddingReset::class);
    $wedding = Wedding::factory()->make(['onboarding_status' => 'incomplete']);
    $wedding->forceFill(['planning_cycle_version' => '3']);
    foreach (['1', '3', '4'] as $version) {
        expect(fn () => $classify->handle($wedding, $version))->toThrow(StaleWeddingCycle::class);
    }
    foreach (['0', '01', '-1', '1.0', '18446744073709551616'] as $version) {
        expect(fn () => $classify->handle($wedding, $version))->toThrow(ValidationException::class);
    }
    expect($wedding->planning_cycle_version)->toBe('3');
});

function seedOrchestrationGraph(string $key): array
{
    $owner = User::factory()->create(['name' => "Owner {$key}"]);
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => "Wedding {$key}",
        'bride_name' => 'Bride',
        'groom_name' => 'Groom',
        'wedding_date' => '2030-11-30',
        'wedding_end_date' => '2030-11-30',
        'onboarding_status' => 'completed',
        'status' => 'Planning',
        'initial_guest_count' => 0,
        'rsvp_max_pax' => 3,
        'rsvp_capacity_enabled' => true,
        'rsvp_capacity' => 50,
        'rsvp_deadline_days_before' => 30,
    ]);
    DB::table('weddings')->where('id', $wedding->id)->update([
        'guest_invitation_token_hash' => str_repeat('h', 64),
        'guest_invitation_token_encrypted' => Crypt::encryptString("invitation-token-{$key}"),
        'guest_invitation_generation' => 4,
        'guest_invitation_expires_at' => now('UTC')->addMonth(),
        'guest_invitation_invalidated_at' => null,
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $guest = Guest::factory()->verified('+62813000999')->for($wedding)->create(['name' => "Guest {$key}"]);
    $challenge = PhoneVerificationChallenge::factory()->for($wedding)->create(['purpose' => 'initial', 'phone_normalized' => '+62813000999']);

    $invited = User::factory()->create();
    $pendingInvitation = WeddingInvitation::factory()->create(['wedding_id' => $wedding->id, 'invited_user_id' => $invited->id, 'invited_by_user_id' => $owner->id, 'accepted_at' => null, 'revoked_at' => null, 'expires_at' => now()->addMonth()]);
    $acceptedInvitation = WeddingInvitation::factory()->create(['wedding_id' => $wedding->id, 'invited_user_id' => $invited->id, 'invited_by_user_id' => $owner->id, 'accepted_at' => now()->subHour(), 'revoked_at' => null, 'expires_at' => now()->addMonth()]);

    DB::table('guest_otp_request_reservations')->insert(['wedding_key' => str_pad(md5("orchestration-{$key}"), 64, 'f'), 'phone_key' => str_repeat('p', 64), 'ip_key' => str_repeat('i', 64), 'reserved_at' => now()]);
    DB::table('sessions')->insert(['id' => "orchestration-session-{$key}", 'user_id' => $owner->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'Pest', 'payload' => 'payload', 'last_activity' => now()->timestamp]);

    return ['wedding' => $wedding, 'owner' => $owner, 'member' => $member, 'guest' => $guest, 'challenge' => $challenge, 'pendingInvitation' => $pendingInvitation, 'acceptedInvitation' => $acceptedInvitation];
}

test('reset commits atomically for an eligible owner and preserves persistent identity', function () {
    ['wedding' => $wedding, 'owner' => $owner, 'pendingInvitation' => $pendingInvitation, 'acceptedInvitation' => $acceptedInvitation] = seedOrchestrationGraph('commit');

    $result = app(ResetWedding::class)->handle($owner, $wedding, '1');

    expect($result['outcome'])->toBe('reset');
    $fresh = $wedding->fresh();
    expect($fresh->id)->toBe($wedding->id)
        ->and($fresh->wedding_name)->toBe('Wedding commit')
        ->and($fresh->bride_name)->toBe('Bride')
        ->and($fresh->groom_name)->toBe('Groom')
        ->and($fresh->wedding_date->format('Y-m-d'))->toBe('2030-11-30')
        ->and($fresh->wedding_end_date->format('Y-m-d'))->toBe('2030-11-30')
        ->and($fresh->initial_guest_count)->toBe(0)
        ->and($fresh->onboarding_status)->toBe('incomplete')
        ->and($fresh->planning_cycle_version)->toBe('2')
        ->and($fresh->guest_invitation_token_hash)->toBeNull()
        ->and($fresh->guest_invitation_token_encrypted)->toBeNull()
        ->and($fresh->guest_invitation_generation)->toBe(5)
        ->and($fresh->guest_invitation_expires_at)->toBeNull()
        ->and($fresh->guest_invitation_invalidated_at)->not->toBeNull()
        ->and($fresh->rsvp_max_pax)->toBe(2)
        ->and($fresh->rsvp_deadline_days_before)->toBe(15)
        ->and($fresh->rsvp_capacity_enabled)->toBeFalse()
        ->and($fresh->rsvp_capacity)->toBeNull();
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
    expect(PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
    expect(WeddingMember::query()->where('wedding_id', $wedding->id)->where('role', 'owner')->sole()->user_id)->toBe($owner->id);
    expect(WeddingMember::query()->where('wedding_id', $wedding->id)->where('role', '!=', 'owner')->count())->toBe(0);
    expect(WeddingInvitation::query()->findOrFail($pendingInvitation->id)->revoked_at)->not->toBeNull();
    expect(WeddingInvitation::query()->findOrFail($acceptedInvitation->id)->revoked_at)->toBeNull();
    expect(DB::table('guest_otp_request_reservations')->count())->toBe(1);
    expect(DB::table('sessions')->where('user_id', $owner->id)->count())->toBe(1);
});

test('reset does not require decrypting the previous invitation ciphertext', function () {
    ['wedding' => $wedding, 'owner' => $owner] = seedOrchestrationGraph('nodecrypt');
    DB::table('weddings')->where('id', $wedding->id)->update(['guest_invitation_token_encrypted' => 'not-a-decryptable-payload']);

    $result = app(ResetWedding::class)->handle($owner, $wedding, '1');

    expect($result['outcome'])->toBe('reset');
    expect(DB::table('weddings')->where('id', $wedding->id)->value('guest_invitation_token_encrypted'))->toBeNull();
});

test('reset refuses ineligible actors without mutating anything', function (string $scenario) {
    ['wedding' => $wedding, 'owner' => $owner, 'member' => $member] = seedOrchestrationGraph('deny'.$scenario);
    $actor = match ($scenario) {
        'member' => $member,
        'outsider' => User::factory()->create(),
        'unverified' => tap($owner, fn ($user) => $user->forceFill(['email_verified_at' => null])->save()),
        'cancelled' => tap($owner, fn ($user) => $wedding->forceFill(['status' => 'Cancelled'])->save()),
        'soft-deleted' => tap($owner, fn ($user) => $wedding->delete()),
        default => throw new LogicException('Unknown scenario'),
    };

    if ($scenario === 'soft-deleted') {
        // The default scope hides a trashed root: authorization is refused before member state is touched.
        expect(fn () => app(ResetWedding::class)->handle($actor, $wedding, '1'))->toThrow(ModelNotFoundException::class);
    } else {
        expect(fn () => app(ResetWedding::class)->handle($actor, $wedding, '1'))->toThrow(AuthorizationException::class);
    }
    expect($wedding->fresh()->planning_cycle_version)->toBe('1')
        ->and($wedding->fresh()->onboarding_status)->toBe('completed');
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(1);
    expect(WeddingMember::query()->where('wedding_id', $wedding->id)->where('role', '!=', 'owner')->count())->toBe(1);
})->with(['member', 'outsider', 'unverified', 'cancelled', 'soft-deleted']);

test('reset accepts a wedding whose calendar lifecycle already completed', function () {
    ['wedding' => $wedding, 'owner' => $owner] = seedOrchestrationGraph('completed');
    DB::table('weddings')->where('id', $wedding->id)->update(['wedding_date' => '2020-01-01', 'wedding_end_date' => '2020-01-02', 'status' => 'Completed']);

    $result = app(ResetWedding::class)->handle($owner->fresh(), $wedding->fresh(), '1');

    expect($result['outcome'])->toBe('reset');
    expect($wedding->fresh()->onboarding_status)->toBe('incomplete');
});

test('reset rolls back completely when cleanup fails mid-transaction', function () {
    ['wedding' => $wedding, 'owner' => $owner, 'pendingInvitation' => $pendingInvitation] = seedOrchestrationGraph('rollback');
    $listener = fn () => throw new RuntimeException('injected cleanup failure');
    Guest::deleting($listener);
    try {
        expect(fn () => app(ResetWedding::class)->handle($owner, $wedding, '1'))->toThrow(RuntimeException::class);
    } finally {
        Guest::flushEventListeners();
    }

    $fresh = $wedding->fresh();
    expect($fresh->onboarding_status)->toBe('completed')
        ->and($fresh->planning_cycle_version)->toBe('1')
        ->and($fresh->rsvp_max_pax)->toBe(3)
        ->and($fresh->rsvp_capacity)->toBe(50)
        ->and($fresh->guest_invitation_token_hash)->toBe(str_repeat('h', 64));
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(1);
    expect(WeddingMember::query()->where('wedding_id', $wedding->id)->where('role', '!=', 'owner')->count())->toBe(1);
    expect(WeddingInvitation::query()->findOrFail($pendingInvitation->id)->revoked_at)->toBeNull();
});

test('reset lost response reconciles with the same expected cycle without writing', function () {
    ['wedding' => $wedding, 'owner' => $owner] = seedOrchestrationGraph('replay');
    $first = app(ResetWedding::class)->handle($owner, $wedding, '1');
    expect($first['outcome'])->toBe('reset');

    $postResetGuest = Guest::factory()->verified('+62813000777')->for($wedding)->create(['name' => 'New Cycle Guest']);

    $second = app(ResetWedding::class)->handle($owner->fresh(), $wedding->fresh(), '1');

    expect($second['outcome'])->toBe('replay');
    expect($wedding->fresh()->planning_cycle_version)->toBe('2');
    expect(Guest::query()->find($postResetGuest->id))->not->toBeNull();
});

test('reset preserves the unsigned bigint ceiling and authorizes before replay disclosure', function () {
    ['wedding' => $wedding, 'owner' => $owner, 'member' => $member] = seedOrchestrationGraph('maximum');
    $maximum = '18446744073709551615';
    $previous = '18446744073709551614';
    $reset = app(ResetWedding::class);
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => $previous]);
    expect($reset->handle($owner, $wedding, $previous))->toBe(['outcome' => 'reset']);
    expect($wedding->fresh()->planning_cycle_version)->toBe($maximum);

    $guest = Guest::factory()->for($wedding)->create();
    $replayState = $wedding->fresh()->getRawOriginal();
    expect($reset->handle($owner, $wedding, $previous))->toBe(['outcome' => 'replay']);
    foreach ([$member, User::factory()->create()] as $unauthorized) {
        expect(fn () => $reset->handle($unauthorized, $wedding, $previous))->toThrow(AuthorizationException::class);
    }
    expect($wedding->fresh()->getRawOriginal())->toBe($replayState);

    DB::table('weddings')->where('id', $wedding->id)->update(['onboarding_status' => 'completed']);
    $completedState = $wedding->fresh()->getRawOriginal();
    expect(fn () => $reset->handle($owner, $wedding, $maximum))->toThrow(StaleWeddingCycle::class);
    config(['wedding-reset.testing_only' => true]);
    Route::middleware(['web', 'auth', 'verified'])->post('/weddings/{wedding}/reset', [WeddingResetController::class, 'store'])->name('weddings.reset.store');
    foreach (['18446744073709551616', '01', '-1', '1.5', '1e2', '', 'abc'] as $invalid) {
        $this->actingAs($owner)->postJson('/weddings/'.$wedding->id.'/reset', [
            'confirmation' => 'RESET', 'expected_cycle' => $invalid,
        ])->assertUnprocessable()->assertJsonValidationErrors('expected_cycle');
    }
    expect($wedding->fresh()->getRawOriginal())->toBe($completedState);
    $this->assertModelExists($guest);
});

test('reset lost response after onboarding completion rejects the stale cycle without deleting new-cycle data', function () {
    ['wedding' => $wedding, 'owner' => $owner] = seedOrchestrationGraph('stale');
    app(ResetWedding::class)->handle($owner, $wedding, '1');
    DB::table('weddings')->where('id', $wedding->id)->update(['onboarding_status' => 'completed']);
    $newCycleGuest = Guest::factory()->verified('+62813000888')->for($wedding)->create(['name' => 'Next Cycle Guest']);

    expect(fn () => app(ResetWedding::class)->handle($owner->fresh(), $wedding->fresh(), '1'))->toThrow(StaleWeddingCycle::class);

    expect($wedding->fresh()->planning_cycle_version)->toBe('2')
        ->and($wedding->fresh()->onboarding_status)->toBe('completed');
    expect(Guest::query()->find($newCycleGuest->id))->not->toBeNull();
});

test('isolated reset endpoint commits, reconciles a replay and rejects a stale cycle truthfully', function () {
    config(['wedding-reset.testing_only' => true]);
    Route::middleware(['web', 'auth', 'verified'])->post('/weddings/{wedding}/reset', [WeddingResetController::class, 'store'])->name('weddings.reset.store');
    ['wedding' => $wedding, 'owner' => $owner, 'member' => $member] = seedOrchestrationGraph('http');

    $response = $this->actingAs($owner)->post('/weddings/'.$wedding->id.'/reset', ['confirmation' => 'RESET', 'expected_cycle' => '1']);
    $response->assertRedirect(route('weddings.onboarding.edit', $wedding));
    expect($wedding->fresh()->onboarding_status)->toBe('incomplete')
        ->and($wedding->fresh()->planning_cycle_version)->toBe('2');

    $postResetGuest = Guest::factory()->verified('+62813000666')->for($wedding)->create(['name' => 'Replay Cycle Guest']);
    $replay = $this->actingAs($owner)->post('/weddings/'.$wedding->id.'/reset', ['confirmation' => 'RESET', 'expected_cycle' => '1']);
    $replay->assertRedirect(route('weddings.onboarding.edit', $wedding));
    expect($wedding->fresh()->planning_cycle_version)->toBe('2');
    expect(Guest::query()->find($postResetGuest->id))->not->toBeNull();

    $memberResponse = $this->actingAs($member)->post('/weddings/'.$wedding->id.'/reset', ['confirmation' => 'RESET', 'expected_cycle' => '2']);
    $memberResponse->assertForbidden();
    expect($wedding->fresh()->planning_cycle_version)->toBe('2');

    DB::table('weddings')->where('id', $wedding->id)->update(['onboarding_status' => 'completed']);
    $stale = $this->actingAs($owner)->postJson('/weddings/'.$wedding->id.'/reset', ['confirmation' => 'RESET', 'expected_cycle' => '1']);
    $stale->assertStatus(409);
    expect($wedding->fresh()->planning_cycle_version)->toBe('2');
});

test('isolated reset endpoint rejects outsiders and unverified accounts without leaking state', function () {
    config(['wedding-reset.testing_only' => true]);
    Route::middleware(['web', 'auth', 'verified'])->post('/weddings/{wedding}/reset', [WeddingResetController::class, 'store'])->name('weddings.reset.store');
    ['wedding' => $wedding] = seedOrchestrationGraph('httpdeny');
    $outsider = User::factory()->create();

    $this->actingAs($outsider)->post('/weddings/'.$wedding->id.'/reset', ['confirmation' => 'RESET', 'expected_cycle' => '1'])->assertForbidden();
    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)->post('/weddings/'.$wedding->id.'/reset', ['confirmation' => 'RESET', 'expected_cycle' => '1'])->assertRedirect(route('verification.notice'));
    expect($wedding->fresh()->planning_cycle_version)->toBe('1');
});
