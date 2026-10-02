<?php

use App\Models\Checklist;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Gate;

test('checklist policy delegates contextual read and write permissions', function (string $role, string $status, bool $read, bool $write) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => $status]);
    if ($role !== 'unrelated') {
        WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => $role]);
    }
    $resource = Checklist::factory()->for($wedding)->create();
    $gate = Gate::forUser($user);
    expect($gate->allows('viewAny', [Checklist::class, $wedding]))->toBe($read);
    expect($gate->allows('view', $resource))->toBe($read);
    expect($gate->allows('create', [Checklist::class, $wedding]))->toBe($write);
    expect($gate->allows('update', $resource))->toBe($write);
    expect($gate->allows('delete', $resource))->toBe($write);
})->with([
    ['owner', 'Planning', true, true],
    ['member', 'Planning', true, false],
    ['unrelated', 'Planning', false, false],
    ['unknown', 'Planning', false, false],
    ['owner', 'Cancelled', true, false],
    ['member', 'Cancelled', false, false],
]);

test('checklist permissions recheck dual roles revoked memberships and deleted parents', function () {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create();
    $joined = Wedding::factory()->create();
    WeddingMember::factory()->owner()->create(['user_id' => $user->id, 'wedding_id' => $owned->id]);
    $membership = WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $joined->id]);
    $ownResource = Checklist::factory()->for($owned)->create();
    $joinedResource = Checklist::factory()->for($joined)->create();
    $gate = Gate::forUser($user);
    expect($gate->allows('update', $ownResource))->toBeTrue();
    expect($gate->allows('update', $joinedResource))->toBeFalse();
    $membership->delete();
    expect($gate->allows('view', $joinedResource))->toBeFalse();
    $owned->delete();
    expect($gate->allows('view', $ownResource))->toBeFalse();
    expect($gate->allows('update', $ownResource))->toBeFalse();
    expect($gate->allows('viewAny', [Checklist::class, $owned]))->toBeFalse();
    expect($gate->allows('create', [Checklist::class, $owned]))->toBeFalse();
});
