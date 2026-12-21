<?php

use App\Actions\WeddingVendors\BuildVendorObligationFingerprint;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\VendorObligationResolution;
use App\Models\Wedding;
use App\Models\WeddingMember;

/** @return array{User, Wedding, Budget, Expense} */
function expenseTerminationReplayContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->create([
        'name' => 'Historical agreement',
        'source' => 'historical_vendor_agreement',
        'canonical_vendor_id' => null,
        'wedding_vendor_id' => null,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);

    return [$user, $wedding, $budget, $expense];
}

/** @return array<string, mixed> */
function expenseTerminationReplayPayload(User $user, Wedding $wedding, Expense $expense, string $key): array
{
    return [
        'expected_cycle' => '1',
        'terminate_obligation' => true,
        'obligation_fingerprint' => app(BuildVendorObligationFingerprint::class)->handle($wedding, $user->id, null, $expense),
        'idempotency_key' => $key,
    ];
}

test('an identical HTTP retry after a committed historical termination returns the stored outcome', function () {
    [$user, $wedding, $budget, $expense] = expenseTerminationReplayContext();
    $payload = expenseTerminationReplayPayload($user, $wedding, $expense, 'http-historical-1');
    $url = route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]);

    $this->actingAs($user)->delete($url, $payload)
        ->assertRedirect(route('weddings.budgets.show', [$wedding, $budget]));
    $this->assertModelMissing($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);

    $this->delete($url, $payload)
        ->assertRedirect(route('weddings.budgets.show', [$wedding, $budget]));

    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
    $this->assertDatabaseCount('expenses', 0);
});

test('an HTTP retry with an unknown key stays an ordinary missing resource', function () {
    [$user, $wedding, $budget, $expense] = expenseTerminationReplayContext();
    $payload = expenseTerminationReplayPayload($user, $wedding, $expense, 'http-historical-2');
    $url = route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]);

    $this->actingAs($user)->delete($url, $payload)->assertRedirect();
    $this->delete($url, [...$payload, 'idempotency_key' => 'different-key'])->assertNotFound();
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});

test('an HTTP retry with the same key but changed fingerprint is a safe conflict', function () {
    [$user, $wedding, $budget, $expense] = expenseTerminationReplayContext();
    $payload = expenseTerminationReplayPayload($user, $wedding, $expense, 'http-historical-3');
    $url = route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]);

    $this->actingAs($user)->delete($url, $payload)->assertRedirect();
    $this->delete($url, [...$payload, 'obligation_fingerprint' => str_repeat('a', 64)])
        ->assertSessionHasErrors('idempotency_key');
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});

test('an HTTP retry by a Member or a foreign Wedding owner is forbidden', function () {
    [$user, $wedding, $budget, $expense] = expenseTerminationReplayContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $foreignOwner = User::factory()->create();
    WeddingMember::factory()->owner()->for($foreignOwner)->for(Wedding::factory()->create())->create();
    $payload = expenseTerminationReplayPayload($user, $wedding, $expense, 'http-historical-4');
    $url = route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]);

    $this->actingAs($user)->delete($url, $payload)->assertRedirect();
    $this->actingAs($member)->delete($url, $payload)->assertForbidden();
    $this->actingAs($foreignOwner)->delete($url, $payload)->assertForbidden();
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});

test('HTTP termination rejects positive unknown or protected payment', function (string $state) {
    [$user, $wedding, $budget, $expense] = expenseTerminationReplayContext();
    if ($state === 'positive') {
        $expense->forceFill(['paid_amount' => '10', 'payment_history_protected' => true])->save();
    } elseif ($state === 'unknown') {
        $expense->forceFill(['paid_amount' => null, 'payment_history_protected' => true])->save();
    } else {
        $expense->forceFill(['payment_history_protected' => true])->save();
    }
    $payload = expenseTerminationReplayPayload($user, $wedding, $expense->fresh(), 'http-historical-5');

    $this->actingAs($user)->delete(route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]), $payload)
        ->assertSessionHasErrors('terminate_obligation');
    $this->assertModelExists($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 0);
})->with(['positive', 'unknown', 'protected']);

test('a stale HTTP termination is rejected without mutation', function () {
    [$user, $wedding, $budget, $expense] = expenseTerminationReplayContext();
    $payload = expenseTerminationReplayPayload($user, $wedding, $expense, 'http-historical-6');
    $expense->forceFill(['name' => 'Changed after confirmation'])->save();
    $url = route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]);

    $this->actingAs($user)->delete($url, $payload)->assertSessionHasErrors('obligation_fingerprint');
    $this->assertModelExists($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 0);
});

test('a conflicting stored key rolls back over HTTP and a new key succeeds', function () {
    [$user, $wedding, $budget, $expense] = expenseTerminationReplayContext();
    $payload = expenseTerminationReplayPayload($user, $wedding, $expense, 'http-historical-7');
    VendorObligationResolution::query()->create([
        'wedding_id_snapshot' => $wedding->id,
        'cycle_token' => '1',
        'vendor_id_snapshot' => null,
        'expense_id_snapshot' => $expense->id,
        'budget_id_snapshot' => $budget->id,
        'actor_id_snapshot' => $user->id,
        'actor_reference' => hash('sha256', 'vendor-obligation-actor|'.$user->id),
        'confirmed_at' => now('UTC'),
        'operation' => 'historical_expense_delete',
        'outcome' => 'terminated',
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
        'state_fingerprint' => str_repeat('b', 64),
        'idempotency_key' => 'http-historical-7',
    ]);
    $url = route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]);

    $this->actingAs($user)->delete($url, $payload)->assertSessionHasErrors('idempotency_key');
    $this->assertModelExists($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);

    $fresh = expenseTerminationReplayPayload($user, $wedding, $expense->fresh(), 'http-historical-8');
    $this->delete($url, $fresh)->assertRedirect();
    $this->assertModelMissing($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 2);
});
