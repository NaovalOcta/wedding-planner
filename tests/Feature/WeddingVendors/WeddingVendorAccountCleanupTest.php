<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

test('manual and automatic account cleanup delete evidence and Vendors before owned categories', function (bool $automatic) {
    $user = User::factory()->deactivatedAt(now('UTC')->subDays(31))->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->for($category)->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create();
    $expense = Expense::factory()->for($budget)->for($vendor)->create();
    $resolutionId = DB::table('vendor_obligation_resolutions')->insertGetId([
        'wedding_id_snapshot' => $wedding->id,
        'cycle_token' => (string) $wedding->planning_cycle_version,
        'vendor_id_snapshot' => $vendor->id,
        'expense_id_snapshot' => $expense->id,
        'budget_id_snapshot' => $budget->id,
        'actor_id_snapshot' => $user->id,
        'actor_reference' => str_repeat('a', 64),
        'confirmed_at' => now('UTC'),
        'operation' => 'termination',
        'outcome' => 'resolved',
        'amount' => 100,
        'paid_amount' => 0,
        'payment_history_protected' => false,
        'state_fingerprint' => str_repeat('b', 64),
        'idempotency_key' => 'account-cleanup-resolution-'.(int) $automatic,
    ]);
    $appointment = Appointment::factory()->for($wedding)->for($vendor)->create();
    $foreign = WeddingVendor::factory()->create();

    if ($automatic) {
        app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at'));
    } else {
        app(PermanentlyDeleteAccount::class)->handle($user);
    }

    $this->assertDatabaseMissing('vendor_obligation_resolutions', ['id' => $resolutionId]);
    foreach ([$user, $category, $vendor, $budget, $expense, $appointment] as $model) {
        $this->assertModelMissing($model);
    }
    $this->assertDatabaseMissing('weddings', ['id' => $wedding->id]);
    $this->assertModelExists($foreign);
})->with(['manual' => [false], 'automatic' => [true]]);

test('account cleanup rejects foreign Vendor dependencies and rolls back account sessions and photo job', function (bool $automatic, string $corruption) {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('v', 40).'.jpg';
    Storage::disk('public')->put($path, 'photo fixture');
    $user = User::factory()->deactivatedAt(now('UTC')->subDays(31))->create(['profile_photo' => $path]);
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->for($category)->create();
    $appointment = Appointment::factory()->for($wedding)->for($vendor)->create();
    if ($corruption === 'category') {
        $foreign = WeddingVendor::factory()->for($category)->create();
    } elseif ($corruption === 'appointment') {
        $foreign = Appointment::factory()->for($vendor)->create();
    } else {
        $foreign = Expense::factory()->for($vendor)->create();
    }
    DB::table('sessions')->insert(['id' => 'vendor-cleanup-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    expect(fn () => $automatic
        ? app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at'))
        : app(PermanentlyDeleteAccount::class)->handle($user))->toThrow(ValidationException::class);

    foreach ([$user, $category, $vendor, $appointment, $foreign] as $model) {
        $this->assertModelExists($model);
    }
    $this->assertDatabaseHas('sessions', ['id' => 'vendor-cleanup-session']);
    $this->assertDatabaseCount('jobs', 0);
    Storage::disk('public')->assertExists($path);
})->with([false, true])->with(['category', 'appointment', 'expense']);

test('deleting an account that is only a Wedding member preserves that Wedding evidence', function () {
    $member = User::factory()->deactivatedAt(now('UTC')->subDays(31))->create();
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $resolutionId = DB::table('vendor_obligation_resolutions')->insertGetId([
        'wedding_id_snapshot' => $wedding->id,
        'cycle_token' => (string) $wedding->planning_cycle_version,
        'vendor_id_snapshot' => null,
        'expense_id_snapshot' => null,
        'budget_id_snapshot' => null,
        'actor_id_snapshot' => $member->id,
        'actor_reference' => str_repeat('c', 64),
        'confirmed_at' => now('UTC'),
        'operation' => 'termination',
        'outcome' => 'resolved',
        'amount' => 0,
        'paid_amount' => 0,
        'payment_history_protected' => false,
        'state_fingerprint' => str_repeat('d', 64),
        'idempotency_key' => 'member-account-preserves-wedding-evidence',
    ]);

    app(PermanentlyDeleteAccount::class)->handle($member);

    $this->assertModelMissing($member);
    $this->assertModelExists($wedding);
    $this->assertDatabaseHas('vendor_obligation_resolutions', ['id' => $resolutionId]);
});
