<?php

use App\Actions\WeddingVendors\BuildWeddingVendorDeletionFingerprints;
use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

test('Vendor policy delegates contextual Wedding lifecycle permissions', function (string $role, string $status, bool $read, bool $write) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => $status]);
    if ($role !== 'unrelated') {
        WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $role]);
    }
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $gate = Gate::forUser($user);

    expect($gate->allows('viewAny', [WeddingVendor::class, $wedding]))->toBe($read);
    expect($gate->allows('view', $vendor))->toBe($read);
    expect($gate->allows('create', [WeddingVendor::class, $wedding]))->toBe($write);
    expect($gate->allows('update', $vendor))->toBe($write);
    expect($gate->allows('delete', $vendor))->toBe($write);
})->with([
    'planning owner' => ['owner', 'Planning', true, true], 'progress owner' => ['owner', 'In Progress', true, true],
    'completed owner' => ['owner', 'Completed', true, true], 'cancelled owner' => ['owner', 'Cancelled', true, false],
    'member' => ['member', 'Planning', true, false], 'cancelled member' => ['member', 'Cancelled', false, false],
    'unrelated' => ['unrelated', 'Planning', false, false],
]);

test('Owner of another Wedding may read as Member but cannot mutate Vendor endpoints or Actions', function () {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();

    $this->actingAs($user)->get(route('weddings.vendors.index', $wedding))->assertOk();
    $this->get(route('weddings.vendors.show', [$wedding, $vendor]))->assertRedirect(route('weddings.vendors.index', $wedding));
    $this->head(route('weddings.vendors.show', [$wedding, $vendor]))->assertRedirect(route('weddings.vendors.index', $wedding));
    $this->post(route('weddings.vendors.store', $wedding), ['expected_cycle' => '1', 'vendor_name' => 'Forbidden'])->assertForbidden();
    $this->patch(route('weddings.vendors.update', [$wedding, $vendor]), ['expected_cycle' => '1', 'vendor_name' => 'Forbidden'])->assertForbidden();
    expect(fn () => app(CreateWeddingVendor::class)->handle($user, $wedding, ['vendor_name' => 'Forbidden']))->toThrow(AuthorizationException::class);
    expect(fn () => app(UpdateWeddingVendor::class)->handle($user, $vendor, ['vendor_name' => 'Forbidden']))->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('wedding_vendors', 1);
    expect($vendor->fresh()->vendor_name)->toBe($vendor->vendor_name);
});

test('scoped binding and direct Action ignore forged parent relations and revoked membership', function () {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $foreign = WeddingVendor::factory()->create();
    $this->actingAs($user)->get(route('weddings.vendors.show', [$owned, $foreign]))->assertNotFound();
    $this->patch(route('weddings.vendors.update', [$owned, $foreign]), ['expected_cycle' => '1', 'vendor_name' => 'Forged'])->assertNotFound();
    $foreign->wedding_id = $owned->id;
    $foreign->setRelation('wedding', $owned);
    expect(fn () => app(UpdateWeddingVendor::class)->handle($user, $foreign, ['vendor_name' => 'Forged']))->toThrow(AuthorizationException::class);
    $vendor = WeddingVendor::factory()->for($owned)->create();
    WeddingMember::query()->where('user_id', $user->id)->delete();
    expect(fn () => app(UpdateWeddingVendor::class)->handle($user, $vendor, ['notes' => 'Forged']))->toThrow(AuthorizationException::class);
    $this->get(route('weddings.vendors.index', $owned))->assertForbidden();
});

test('HTTP deletion requires confirmation and current Owner authority and returns named redirect without preview', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $fingerprint = app(BuildWeddingVendorDeletionFingerprints::class)->handle(
        $wedding,
        new Collection([$vendor->fresh()]),
    )[(string) $vendor->id];
    $url = route('weddings.vendors.destroy', [$wedding, $vendor]);
    $this->actingAs($member)->delete($url, ['confirmed' => true, 'expected_cycle' => '1'])->assertForbidden();
    $this->actingAs($owner)->delete($url, ['expected_cycle' => '1'])->assertSessionHasErrors('confirmed');
    $this->assertModelExists($vendor);
    $this->delete($url, [
        'confirmed' => true,
        'deletion_fingerprint' => $fingerprint,
        'expected_cycle' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect(route('weddings.vendors.index', $wedding));
    $this->assertModelMissing($vendor);
    $this->delete($url, ['confirmed' => true, 'expected_cycle' => '1'])->assertNotFound();
});

test('Vendor routes inherit login email verification and active account restrictions', function (string $state) {
    $wedding = Wedding::factory()->create();
    $url = route('weddings.vendors.index', $wedding);
    if ($state === 'guest') {
        $this->get($url)->assertRedirect(route('login.owner'));
    } elseif ($state === 'unverified') {
        $this->actingAs(User::factory()->unverified()->create())->get($url)->assertRedirect(route('verification.notice'));
    } else {
        $this->actingAs(User::factory()->deactivatedAt(now())->create())->get($url)->assertRedirect(route('account.reactivate.show'));
    }
})->with(['guest', 'unverified', 'deactivated']);
