<?php

use App\Actions\Expenses\DeleteExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Actions\WeddingVendors\BuildVendorObligationFingerprint;
use App\Actions\WeddingVendors\BuildWeddingVendorDeletionFingerprints;
use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Actions\WeddingVendors\ResolveVendorObligation;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\VendorObligationResolution;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** @return array{User, Wedding, Budget, WeddingVendor, Expense} */
function vendorFinancialDeletionContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = app(CreateWeddingVendor::class)->handle($user, $wedding, [
        'vendor_name' => 'Photographer',
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => (string) $budget->id,
        'agreed_price' => '100',
    ]);
    $expense = Expense::query()->where('canonical_vendor_id', $vendor->id)->sole();

    return [$user, $wedding, $budget, $vendor, $expense];
}

/** @param array<string, mixed> $extra */
function vendorTerminationPayload(User $user, Wedding $wedding, WeddingVendor $vendor, Expense $expense, string $key, array $extra = []): array
{
    return [
        'confirmed' => true,
        'deletion_fingerprint' => app(BuildWeddingVendorDeletionFingerprints::class)
            ->handle($wedding, new EloquentCollection([$vendor]))[(string) $vendor->id],
        'terminate_obligation' => true,
        'obligation_fingerprint' => app(BuildVendorObligationFingerprint::class)->handle($wedding, $user->id, $vendor, $expense),
        'idempotency_key' => $key,
        ...$extra,
    ];
}

test('Vendor deletion with fresh attestation terminates an eligible unpaid obligation and keeps durable evidence', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $payload = vendorTerminationPayload($user, $wedding, $vendor, $expense, 'vendor-delete-1');

    $this->actingAs($user)->delete(route('weddings.vendors.destroy', [$wedding, $vendor]), [
        'expected_cycle' => '1',
        ...$payload,
    ])->assertRedirect(route('weddings.vendors.index', $wedding));

    $this->assertModelMissing($vendor);
    $this->assertModelMissing($expense);
    $evidence = VendorObligationResolution::query()->sole();
    expect($evidence->wedding_id_snapshot)->toBe($wedding->id)
        ->and($evidence->vendor_id_snapshot)->toBe($vendor->id)
        ->and($evidence->expense_id_snapshot)->toBe($expense->id)
        ->and($evidence->budget_id_snapshot)->toBe($expense->budget_id)
        ->and($evidence->actor_id_snapshot)->toBe($user->id)
        ->and($evidence->operation)->toBe(ResolveVendorObligation::OPERATION_VENDOR_DELETE)
        ->and($evidence->outcome)->toBe(ResolveVendorObligation::OUTCOME_TERMINATED)
        ->and($evidence->paid_amount)->toBe('0')
        ->and($evidence->payment_history_protected)->toBeFalse()
        ->and($evidence->idempotency_key)->toBe('vendor-delete-1');
});

test('Vendor deletion without attestation keeps the unpaid obligation as Historical and writes no evidence', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $this->actingAs($user)->delete(route('weddings.vendors.destroy', [$wedding, $vendor]), [
        'expected_cycle' => '1',
        'confirmed' => true,
        'deletion_fingerprint' => app(BuildWeddingVendorDeletionFingerprints::class)
            ->handle($wedding, new EloquentCollection([$vendor]))[(string) $vendor->id],
    ])->assertRedirect(route('weddings.vendors.index', $wedding));

    $this->assertModelMissing($vendor);
    expect($expense->fresh()->source->value)->toBe('historical_vendor_agreement')
        ->and($expense->fresh()->canonical_vendor_id)->toBeNull()
        ->and($expense->fresh()->wedding_vendor_id)->toBeNull();
    $this->assertDatabaseCount('vendor_obligation_resolutions', 0);
});

test('Vendor deletion refuses termination for positive unknown or protected payment', function (string $state) {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    if ($state === 'positive') {
        app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '25']);
    } elseif ($state === 'unknown') {
        $expense->forceFill(['paid_amount' => null, 'payment_history_protected' => true])->save();
    } else {
        $expense->forceFill(['payment_history_protected' => true])->save();
    }
    $expense->refresh();
    $payload = vendorTerminationPayload($user, $wedding, $vendor, $expense, 'vendor-delete-refused');

    try {
        app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true, ...$payload]);
        $this->fail('A protected obligation was terminated.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('terminate_obligation');
    }

    $this->assertModelExists($vendor);
    $this->assertModelExists($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 0);
})->with(['positive', 'unknown', 'protected']);

test('Vendor deletion rejects a stale obligation fingerprint without partial writes', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $payload = vendorTerminationPayload($user, $wedding, $vendor, $expense, 'vendor-delete-stale');
    $vendor->forceFill(['booking_status' => 'booked'])->save();
    $freshDeletionFingerprint = app(BuildWeddingVendorDeletionFingerprints::class)
        ->handle($wedding, new EloquentCollection([$vendor]))[(string) $vendor->id];

    try {
        app(DeleteWeddingVendor::class)->handle($user, $vendor, [
            'confirmed' => true,
            'deletion_fingerprint' => $freshDeletionFingerprint,
            'terminate_obligation' => true,
            'obligation_fingerprint' => $payload['obligation_fingerprint'],
            'idempotency_key' => 'vendor-delete-stale',
        ]);
        $this->fail('A stale obligation fingerprint was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('obligation_fingerprint');
    }

    $this->assertModelExists($vendor);
    $this->assertModelExists($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 0);
});

test('Cancel with attestation terminates the obligation while keeping the cancelled Vendor and Appointments', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $appointment = Appointment::factory()->for($wedding)->for($vendor)->create();
    $fingerprint = app(BuildVendorObligationFingerprint::class)->handle($wedding, $user->id, $vendor, $expense);

    app(UpdateWeddingVendor::class)->handle($user, $vendor, [
        'booking_status' => 'cancelled',
        'terminate_obligation' => true,
        'obligation_fingerprint' => $fingerprint,
        'idempotency_key' => 'vendor-cancel-1',
    ]);

    expect($vendor->fresh()->booking_status->value)->toBe('cancelled')
        ->and($vendor->fresh()->agreed_price)->toBe('100');
    $this->assertModelMissing($expense);
    $this->assertModelExists($appointment);
    $evidence = VendorObligationResolution::query()->sole();
    expect($evidence->operation)->toBe(ResolveVendorObligation::OPERATION_VENDOR_CANCEL)
        ->and($evidence->vendor_id_snapshot)->toBe($vendor->id)
        ->and($evidence->expense_id_snapshot)->toBe($expense->id);
});

test('Cancel termination replays idempotently and rejects a reused key for different state', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $fingerprint = app(BuildVendorObligationFingerprint::class)->handle($wedding, $user->id, $vendor, $expense);
    $payload = [
        'booking_status' => 'cancelled',
        'terminate_obligation' => true,
        'obligation_fingerprint' => $fingerprint,
        'idempotency_key' => 'vendor-cancel-replay',
    ];

    app(UpdateWeddingVendor::class)->handle($user, $vendor, $payload);
    app(UpdateWeddingVendor::class)->handle($user, $vendor->fresh(), $payload);

    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);

    expect(fn () => app(UpdateWeddingVendor::class)->handle($user, $vendor->fresh(), [
        ...$payload,
        'obligation_fingerprint' => str_repeat('a', 64),
    ]))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});

test('Historical obligation requires full termination evidence before direct deletion', function () {
    [$user, $wedding, $budget] = vendorFinancialDeletionContext();
    $historical = Expense::factory()->for($budget)->create([
        'name' => 'Historical agreement',
        'source' => 'historical_vendor_agreement',
        'canonical_vendor_id' => null,
        'wedding_vendor_id' => null,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    $fingerprint = app(BuildVendorObligationFingerprint::class)->handle($wedding, $user->id, null, $historical);

    expect(fn () => app(DeleteExpense::class)->handle($user, $historical, []))
        ->toThrow(ValidationException::class);
    $this->assertModelExists($historical);

    app(DeleteExpense::class)->handle($user, $historical, [
        'terminate_obligation' => true,
        'obligation_fingerprint' => $fingerprint,
        'idempotency_key' => 'historical-delete-1',
    ]);

    $this->assertModelMissing($historical);
    $evidence = VendorObligationResolution::query()->sole();
    expect($evidence->operation)->toBe(ResolveVendorObligation::OPERATION_HISTORICAL_DELETE)
        ->and($evidence->vendor_id_snapshot)->toBeNull()
        ->and($evidence->expense_id_snapshot)->toBe($historical->id);
});

test('Historical deletion refuses positive unknown or protected payment even with a fingerprint', function (string $state) {
    [$user, $wedding, $budget] = vendorFinancialDeletionContext();
    $historical = Expense::factory()->for($budget)->create([
        'name' => 'Historical agreement',
        'source' => 'historical_vendor_agreement',
        'canonical_vendor_id' => null,
        'wedding_vendor_id' => null,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    if ($state === 'positive') {
        $historical->forceFill(['paid_amount' => '25'])->save();
    } elseif ($state === 'unknown') {
        $historical->forceFill(['paid_amount' => null, 'payment_history_protected' => true])->save();
    } else {
        $historical->forceFill(['payment_history_protected' => true])->save();
    }
    $historical->refresh();
    $fingerprint = app(BuildVendorObligationFingerprint::class)->handle($wedding, $user->id, null, $historical);

    expect(fn () => app(DeleteExpense::class)->handle($user, $historical, [
        'terminate_obligation' => true,
        'obligation_fingerprint' => $fingerprint,
        'idempotency_key' => 'historical-delete-refused',
    ]))->toThrow(ValidationException::class);

    $this->assertModelExists($historical);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 0);
})->with(['positive', 'unknown', 'protected']);

test('Historical Expense authority locks identity and allows only payment Description and notes', function () {
    [$user, , $budget] = vendorFinancialDeletionContext();
    $historical = Expense::factory()->for($budget)->create([
        'name' => 'Historical agreement',
        'vendor_name' => 'Snapshot Vendor',
        'source' => 'historical_vendor_agreement',
        'canonical_vendor_id' => null,
        'wedding_vendor_id' => null,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
        'expense_date' => '2027-01-15',
    ]);
    $update = app(UpdateExpense::class);

    expect(fn () => $update->handle($user, $historical, ['amount' => '200']))->toThrow(ValidationException::class);
    expect(fn () => $update->handle($user, $historical, ['name' => 'Changed']))->toThrow(ValidationException::class);
    expect(fn () => $update->handle($user, $historical, ['wedding_vendor_id' => null]))->toThrow(ValidationException::class);

    $updated = $update->handle($user, $historical, [
        'paid_amount' => '10',
        'description' => 'Historical note',
        'notes' => 'Operator note',
    ]);

    expect($updated->paid_amount)->toBe('10')
        ->and($updated->payment_history_protected)->toBeTrue()
        ->and($updated->description)->toBe('Historical note')
        ->and($updated->notes)->toBe('Operator note')
        ->and($updated->amount)->toBe('100')
        ->and($updated->name)->toBe('Historical agreement')
        ->and($updated->vendor_name)->toBe('Snapshot Vendor')
        ->and($updated->expense_date->toDateString())->toBe('2027-01-15');
});

test('Auto Active Expense cannot be deleted directly even with termination fields', function () {
    [$user, , , , $expense] = vendorFinancialDeletionContext();
    $fingerprint = app(BuildVendorObligationFingerprint::class)->handle(Wedding::query()->findOrFail($expense->budget->wedding_id), $user->id, $expense->canonicalVendor, $expense);

    expect(fn () => app(DeleteExpense::class)->handle($user, $expense, [
        'terminate_obligation' => true,
        'obligation_fingerprint' => $fingerprint,
        'idempotency_key' => 'auto-direct-delete',
    ]))->toThrow(ValidationException::class);
    $this->assertModelExists($expense);
});

test('Evidence access boundary admits only the Wedding owner', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $foreignOwner = User::factory()->create();
    $foreignWedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($foreignOwner)->for($foreignWedding)->create();

    app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true,
        ...vendorTerminationPayload($user, $wedding, $vendor, $expense, 'boundary-1')]);
    $evidence = VendorObligationResolution::query()->sole();

    expect(Gate::forUser($user)->allows('view', $evidence))->toBeTrue()
        ->and(Gate::forUser($user)->allows('viewAny', [VendorObligationResolution::class, $wedding]))->toBeTrue()
        ->and(Gate::forUser($member)->allows('view', $evidence))->toBeFalse()
        ->and(Gate::forUser($foreignOwner)->allows('view', $evidence))->toBeFalse()
        ->and(Gate::forUser($foreignOwner)->allows('viewAny', [VendorObligationResolution::class, $wedding]))->toBeFalse();

    expect(fn () => Gate::forUser($member)->authorize('view', $evidence))->toThrow(AuthorizationException::class);
});

test('Evidence from a deleted source row survives and remains scoped to its Wedding', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true,
        ...vendorTerminationPayload($user, $wedding, $vendor, $expense, 'survival-1')]);

    $this->assertModelMissing($vendor);
    $this->assertModelMissing($expense);
    $evidence = VendorObligationResolution::query()->sole();
    expect($evidence->wedding_id_snapshot)->toBe($wedding->id)
        ->and($evidence->cycle_token)->toBe('1')
        ->and(Gate::forUser($user)->allows('view', $evidence))->toBeTrue();
});

test('A conflicting idempotency key rolls back the whole obligation removal', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    VendorObligationResolution::query()->create([
        'wedding_id_snapshot' => $wedding->id,
        'cycle_token' => '1',
        'vendor_id_snapshot' => $vendor->id,
        'expense_id_snapshot' => $expense->id,
        'budget_id_snapshot' => $expense->budget_id,
        'actor_id_snapshot' => $user->id,
        'actor_reference' => hash('sha256', 'vendor-obligation-actor|'.$user->id),
        'confirmed_at' => now('UTC'),
        'operation' => ResolveVendorObligation::OPERATION_VENDOR_DELETE,
        'outcome' => ResolveVendorObligation::OUTCOME_TERMINATED,
        'amount' => (string) $expense->amount,
        'paid_amount' => '0',
        'payment_history_protected' => false,
        'state_fingerprint' => str_repeat('b', 64),
        'idempotency_key' => 'conflicting-key',
    ]);

    expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true,
        ...vendorTerminationPayload($user, $wedding, $vendor, $expense, 'conflicting-key')]))
        ->toThrow(ValidationException::class);

    $this->assertModelExists($vendor);
    $this->assertModelExists($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});

test('Bulk Vendor deletion rejects termination fields and keeps obligations Historical', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $fingerprints = app(BuildWeddingVendorDeletionFingerprints::class)->handle($wedding, new EloquentCollection([$vendor]));
    $this->actingAs($user)->deleteJson(route('weddings.vendors.bulk-destroy', $wedding), [
        'expected_cycle' => '1',
        'ids' => [(string) $vendor->id],
        'deletion_fingerprints' => $fingerprints,
        'confirmed' => true,
        'terminate_obligation' => true,
        'obligation_fingerprint' => str_repeat('c', 64),
        'idempotency_key' => 'bulk-termination',
    ])->assertUnprocessable();
    $this->assertModelExists($vendor);
    $this->assertModelExists($expense);

    $this->deleteJson(route('weddings.vendors.bulk-destroy', $wedding), [
        'expected_cycle' => '1',
        'ids' => [(string) $vendor->id],
        'deletion_fingerprints' => $fingerprints,
        'confirmed' => true,
    ])->assertRedirect();
    $this->assertModelMissing($vendor);
    expect($expense->fresh()->source->value)->toBe('historical_vendor_agreement');
    $this->assertDatabaseCount('vendor_obligation_resolutions', 0);
});

test('a Cancelled Vendor locks price and target while authorized payment corrections remain available', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $otherBudget = Budget::factory()->for($wedding)->create();
    $cancelled = app(UpdateWeddingVendor::class)->handle($user, $vendor, ['booking_status' => 'cancelled']);

    expect(fn () => app(UpdateWeddingVendor::class)->handle($user, $cancelled, ['agreed_price' => '150']))
        ->toThrow(ValidationException::class);
    expect(fn () => app(UpdateWeddingVendor::class)->handle($user, $cancelled, ['budget_id' => (string) $otherBudget->id]))
        ->toThrow(ValidationException::class);

    $updated = app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '10']);

    expect($updated->paid_amount)->toBe('10')
        ->and($updated->payment_history_protected)->toBeTrue()
        ->and($vendor->fresh()->booking_status->value)->toBe('cancelled')
        ->and($vendor->fresh()->agreed_price)->toBe('100')
        ->and($expense->fresh()->canonical_vendor_id)->toBe($vendor->id);
});

test('an identical HTTP retry after a committed Vendor termination returns the stored outcome', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $payload = ['expected_cycle' => '1', ...vendorTerminationPayload($user, $wedding, $vendor, $expense, 'http-vendor-1')];
    $url = route('weddings.vendors.destroy', [$wedding, $vendor]);

    $this->actingAs($user)->delete($url, $payload)
        ->assertRedirect(route('weddings.vendors.index', $wedding));
    $this->assertModelMissing($vendor);
    $this->assertModelMissing($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);

    $this->delete($url, $payload)
        ->assertRedirect(route('weddings.vendors.index', $wedding));
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});

test('Vendor termination retry with an unknown key stays a 404', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $payload = ['expected_cycle' => '1', ...vendorTerminationPayload($user, $wedding, $vendor, $expense, 'http-vendor-2')];
    $url = route('weddings.vendors.destroy', [$wedding, $vendor]);

    $this->actingAs($user)->delete($url, $payload)->assertRedirect();
    $this->delete($url, [...$payload, 'idempotency_key' => 'different-key'])->assertNotFound();
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});

test('Vendor termination retry with a changed fingerprint is a safe conflict', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $payload = ['expected_cycle' => '1', ...vendorTerminationPayload($user, $wedding, $vendor, $expense, 'http-vendor-3')];
    $url = route('weddings.vendors.destroy', [$wedding, $vendor]);

    $this->actingAs($user)->delete($url, $payload)->assertRedirect();
    $this->delete($url, [...$payload, 'obligation_fingerprint' => str_repeat('a', 64)])
        ->assertSessionHasErrors('idempotency_key');
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});

test('Vendor termination retry by a Member is forbidden', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $payload = ['expected_cycle' => '1', ...vendorTerminationPayload($user, $wedding, $vendor, $expense, 'http-vendor-4')];
    $url = route('weddings.vendors.destroy', [$wedding, $vendor]);

    $this->actingAs($user)->delete($url, $payload)->assertRedirect();
    $this->actingAs($member)->delete($url, $payload)->assertForbidden();
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});

test('an injected evidence write failure rolls back the obligation removal and a later retry succeeds', function () {
    [$user, $wedding, , $vendor, $expense] = vendorFinancialDeletionContext();
    Event::listen(QueryExecuted::class, function (QueryExecuted $event): void {
        if (str_starts_with(strtolower($event->sql), 'insert into `vendor_obligation_resolutions`')) {
            throw new RuntimeException('injected evidence failure');
        }
    });
    try {
        expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $vendor, [
            'confirmed' => true,
            ...vendorTerminationPayload($user, $wedding, $vendor, $expense, 'injected-failure'),
        ]))->toThrow(ValidationException::class);
    } finally {
        Event::forget(QueryExecuted::class);
    }

    $this->assertModelExists($vendor);
    $this->assertModelExists($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 0);

    app(DeleteWeddingVendor::class)->handle($user, $vendor, [
        'confirmed' => true,
        ...vendorTerminationPayload($user, $wedding, $vendor, $expense, 'injected-failure-retry'),
    ]);
    $this->assertModelMissing($vendor);
    $this->assertModelMissing($expense);
    $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
});
