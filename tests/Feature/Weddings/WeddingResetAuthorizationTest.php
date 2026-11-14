<?php

use App\Actions\Weddings\AuthorizeWeddingReset;
use App\Actions\Weddings\ClassifyWeddingReset;
use App\Actions\Weddings\PrepareWeddingReset;
use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Actions\Weddings\StaleWeddingCycle;
use App\Http\Requests\Weddings\ResetWeddingRequest;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;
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
