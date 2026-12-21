<?php

use App\Actions\Appointments\UpdateAppointment;
use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\Expenses\UpdateExpense;
use App\Actions\WeddingVendors\BuildWeddingVendorDeletionFingerprints;
use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Enums\ExpenseSource;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/** @return array{User, Wedding, WeddingVendor} */
function vendorDeletionContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding, WeddingVendor::factory()->for($wedding)->create()];
}

test('single Vendor deletion rejects a confirmation made stale by a new Appointment', function () {
    [$user, $wedding, $vendor] = vendorDeletionContext();
    $fingerprints = app(BuildWeddingVendorDeletionFingerprints::class)->handle(
        $wedding,
        new Collection([$vendor]),
    );
    $appointment = Appointment::factory()->for($wedding)->for($vendor)->create();

    $this->actingAs($user)->delete(route('weddings.vendors.destroy', [$wedding, $vendor]), [
        'expected_cycle' => '1',
        'confirmed' => true,
        'deletion_fingerprint' => $fingerprints[(string) $vendor->id],
    ])->assertSessionHasErrors('deletion_fingerprint');

    $this->assertModelExists($vendor);
    $this->assertModelExists($appointment);
});

test('single Vendor deletion rejects a confirmation made stale by a payment update', function () {
    [$user, $wedding] = vendorDeletionContext();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = app(CreateWeddingVendor::class)->handle($user, $wedding, [
        'vendor_name' => 'Photographer',
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => (string) $budget->id,
        'agreed_price' => '100',
    ]);
    $expense = Expense::query()->where('canonical_vendor_id', $vendor->id)->sole();
    $fingerprint = app(BuildWeddingVendorDeletionFingerprints::class)->handle(
        $wedding,
        new Collection([$vendor]),
    )[(string) $vendor->id];
    app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '10']);

    $this->actingAs($user)->delete(route('weddings.vendors.destroy', [$wedding, $vendor]), [
        'expected_cycle' => '1',
        'confirmed' => true,
        'deletion_fingerprint' => $fingerprint,
    ])->assertSessionHasErrors('deletion_fingerprint');

    $this->assertModelExists($vendor);
    expect($expense->fresh()->source)->toBe(ExpenseSource::VendorAgreement)
        ->and($expense->fresh()->paid_amount)->toBe('10')
        ->and($expense->fresh()->canonical_vendor_id)->toBe($vendor->id);
});

test('single Vendor deletion accepts fresh confirmation for paid obligation and preserves protection', function () {
    [$user, $wedding] = vendorDeletionContext();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = app(CreateWeddingVendor::class)->handle($user, $wedding, [
        'vendor_name' => 'Photographer',
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => (string) $budget->id,
        'agreed_price' => '100',
    ]);
    $expense = Expense::query()->where('canonical_vendor_id', $vendor->id)->sole();
    $expense->forceFill(['paid_amount' => '25', 'payment_history_protected' => false])->save();
    $fingerprint = app(BuildWeddingVendorDeletionFingerprints::class)->handle(
        $wedding,
        new Collection([$vendor]),
    )[(string) $vendor->id];

    $this->actingAs($user)->delete(route('weddings.vendors.destroy', [$wedding, $vendor]), [
        'expected_cycle' => '1',
        'confirmed' => true,
        'deletion_fingerprint' => $fingerprint,
    ])->assertRedirect(route('weddings.vendors.index', $wedding));

    expect($expense->fresh()->payment_history_protected)->toBeTrue()
        ->and($expense->fresh()->source)->toBe(ExpenseSource::HistoricalVendorAgreement);
    $this->assertModelMissing($vendor);
    $this->assertModelExists($expense);
});

test('bulk Vendor deletion rejects a stale fingerprint without partially deleting the selection', function () {
    [$user, $wedding] = vendorDeletionContext();
    $vendors = WeddingVendor::factory()->count(2)->for($wedding)->create();
    $fingerprints = app(BuildWeddingVendorDeletionFingerprints::class)->handle($wedding, $vendors);
    $vendors->first()->forceFill(['vendor_name' => 'Changed after confirmation'])->save();

    $this->actingAs($user)->deleteJson(route('weddings.vendors.bulk-destroy', $wedding), [
        'expected_cycle' => '1',
        'ids' => $vendors->map(fn (WeddingVendor $vendor): string => (string) $vendor->id)->all(),
        'deletion_fingerprints' => $fingerprints,
        'confirmed' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('ids');

    foreach ($vendors as $vendor) {
        $this->assertModelExists($vendor);
    }
});

test('single deletion preserves the Appointment error key for a foreign recurrence group', function () {
    [$user, $wedding, $vendor] = vendorDeletionContext();
    $group = RecurrenceGroup::factory()->create();
    $appointment = Appointment::factory()->for($wedding)->for($vendor)->create(['recurrence_group_id' => $group->id, 'recurrence_sequence' => 1]);

    try {
        app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]);
        $this->fail('A foreign recurrence group was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('appointment');
    }

    $this->assertModelExists($vendor);
    $this->assertModelExists($appointment);
    $this->assertModelExists($group);
});

test('confirmed deletion processes current dependencies while preserving complete Expense history', function () {
    [$user, $wedding, $vendor] = vendorDeletionContext();
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->for($vendor)->create(['vendor_name' => 'Historical name', 'amount' => '999999999999999', 'payment_status' => 'legacy']);
    $before = $expense->fresh()->getAttributes();
    $summaryBefore = app(GetWeddingBudgetSummary::class)->handle($user, $wedding);
    $survivor = Appointment::factory()->for($wedding)->create();
    $foreign = Appointment::factory()->create();
    $other = WeddingVendor::factory()->for($wedding)->create();
    $otherAppointment = Appointment::factory()->for($wedding)->for($other)->create();
    $appointments = collect([['appointment_date' => '2028-01-01'], ['appointment_date' => '2020-01-01'], ['is_cancelled' => true], ['start_time' => null, 'duration' => null]])->map(fn (array $state) => Appointment::factory()->for($wedding)->for($vendor)->create($state));
    $late = Appointment::factory()->for($wedding)->for($vendor)->create();

    app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]);

    $this->assertModelMissing($vendor);
    foreach ($appointments->push($late) as $appointment) {
        $this->assertModelMissing($appointment);
    }
    expect($expense->fresh()->getAttributes())->toBe([...$before, 'wedding_vendor_id' => null]);
    $this->assertModelExists($survivor);
    $this->assertModelExists($foreign);
    $this->assertModelExists($otherAppointment);
    expect($budget->fresh()->estimated_amount)->toBe($budget->estimated_amount);
    expect(app(GetWeddingBudgetSummary::class)->handle($user, $wedding))->toBe($summaryBefore);
});

test('Vendor deletion retains each live agreement as a Historical Expense', function (
    string $paymentState,
    ?string $paidAmount,
    ?bool $expectedProtection,
) {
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

    if ($paymentState === 'paid') {
        app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '25']);
    } elseif ($paymentState === 'unknown') {
        $expense->forceFill([
            'paid_amount' => null,
            'payment_history_protected' => true,
        ])->save();
    } elseif ($paymentState === 'protected_zero') {
        $expense->forceFill(['payment_history_protected' => true])->save();
    }

    $historicalValues = [
        'name' => $expense->name,
        'vendor_name' => $expense->vendor_name,
        'amount' => $expense->amount,
        'paid_amount' => $paidAmount,
        'expense_date' => $expense->expense_date->toDateString(),
    ];

    app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]);

    $expense->refresh();
    expect($expense->source)->toBe(ExpenseSource::HistoricalVendorAgreement)
        ->and($expense->canonical_vendor_id)->toBeNull()
        ->and($expense->wedding_vendor_id)->toBeNull()
        ->and($expense->name)->toBe($historicalValues['name'])
        ->and($expense->vendor_name)->toBe($historicalValues['vendor_name'])
        ->and($expense->amount)->toBe($historicalValues['amount'])
        ->and($expense->paid_amount)->toBe($historicalValues['paid_amount'])
        ->and($expense->expense_date->toDateString())->toBe($historicalValues['expense_date'])
        ->and($expense->payment_history_protected)->toBe($expectedProtection);

    $this->assertModelMissing($vendor);
    $this->assertModelExists($expense);
})->with([
    'known unpaid obligation' => ['unpaid', '0', false],
    'partially paid obligation' => ['paid', '25', true],
    'unknown payment obligation' => ['unknown', null, true],
    'protected zero payment' => ['protected_zero', '0', true],
]);

test('deletion requires explicit confirmation even without dependencies', function (array $confirmation) {
    [$user, $wedding, $vendor] = vendorDeletionContext();
    expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $vendor, $confirmation))->toThrow(ValidationException::class);
    $this->assertModelExists($vendor);
})->with(['missing' => [[]], 'false' => [['confirmed' => false]], 'null' => [['confirmed' => null]]]);

test('deletion refuses corrupt foreign references before any mutation', function (string $corruption) {
    [$user, $wedding, $vendor] = vendorDeletionContext();
    $ownBudget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($ownBudget)->for($vendor)->create();
    $appointment = Appointment::factory()->for($wedding)->for($vendor)->create();
    if ($corruption === 'expense') {
        $foreign = Expense::factory()->for($vendor)->create();
    } elseif ($corruption === 'appointment') {
        $foreign = Appointment::factory()->for($vendor)->create();
    } else {
        $category = BudgetCategory::factory()->custom(Wedding::factory()->create())->create();
        WeddingVendor::query()->whereKey($vendor->id)->update(['budget_category_id' => $category->id]);
    }

    expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]))->toThrow(ValidationException::class);

    $this->assertModelExists($vendor);
    $this->assertModelExists($appointment);
    expect($expense->fresh()->wedding_vendor_id)->toBe($vendor->id);
    if (isset($foreign)) {
        $this->assertModelExists($foreign);
        expect($foreign->fresh()->wedding_vendor_id)->toBe($vendor->id);
    }
})->with(['expense', 'appointment', 'category']);

test('each failed deletion stage rolls back detach appointments and Vendor without success', function (string $stage) {
    [$user, $wedding, $vendor] = vendorDeletionContext();
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->for($vendor)->create();
    $appointment = Appointment::factory()->for($wedding)->for($vendor)->create();
    Event::listen(QueryExecuted::class, function (QueryExecuted $event) use ($stage): void {
        $sql = strtolower($event->sql);
        if (($stage === 'detach' && str_starts_with($sql, 'update `expenses`'))
            || ($stage === 'appointments' && str_starts_with($sql, 'delete from `appointments`'))
            || ($stage === 'vendor' && str_starts_with($sql, 'delete from `wedding_vendors`'))) {
            throw new RuntimeException('injected deletion failure');
        }
    });
    try {
        expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]))->toThrow(ValidationException::class);
    } finally {
        Event::forget(QueryExecuted::class);
    }
    $this->assertModelExists($vendor);
    $this->assertModelExists($appointment);
    expect($expense->fresh()->wedding_vendor_id)->toBe($vendor->id);
})->with(['detach', 'appointments', 'vendor']);

test('direct deletion rejects Member forged relation revoked membership and trashed Wedding', function () {
    [$user, $wedding, $vendor] = vendorDeletionContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    expect(fn () => app(DeleteWeddingVendor::class)->handle($member, $vendor, ['confirmed' => true]))->toThrow(AuthorizationException::class);
    $foreign = WeddingVendor::factory()->create();
    $foreign->wedding_id = $wedding->id;
    $foreign->setRelation('wedding', $wedding);
    expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $foreign, ['confirmed' => true]))->toThrow(AuthorizationException::class);
    WeddingMember::query()->where('user_id', $user->id)->delete();
    expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]))->toThrow(AuthorizationException::class);
    $wedding->delete();
    expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]))->toThrow(ModelNotFoundException::class);
    $this->assertModelExists($vendor);
});

test('Vendor subset deletion preserves detached siblings stable metadata and unrelated empty groups', function () {
    [$user,$wedding,$vendor] = vendorDeletionContext();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $first = Appointment::factory()->inGroup($group, 1)->for($vendor)->create();
    $survivor = Appointment::factory()->inGroup($group, 2)->cancelled()->create(['appointment_date' => '2027-01-16']);
    $other = WeddingVendor::factory()->for($wedding)->create();
    $reassigned = Appointment::factory()->inGroup($group, 3)->for($vendor)->create(['appointment_date' => '2027-01-17']);
    app(UpdateAppointment::class)->handle($user, $reassigned, ['wedding_vendor_id' => $other->id]);
    $unrelated = RecurrenceGroup::factory()->for($wedding)->create();
    app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]);
    $this->assertModelMissing($first);
    $this->assertModelExists($survivor);
    $this->assertModelExists($reassigned);
    $this->assertModelExists($group);
    $this->assertModelExists($unrelated);
    expect($group->fresh()->anchor_date->format('Y-m-d'))->toBe('2027-01-15')->and($group->recurrence_count)->toBe(3);
});

test('Vendor deletion removes only affected empty groups and rolls back group failures', function (bool $fail) {
    [$user,$wedding,$vendor] = vendorDeletionContext();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $child = Appointment::factory()->inGroup($group, 1)->for($vendor)->create();
    $unrelated = RecurrenceGroup::factory()->for($wedding)->create();
    if ($fail) {
        Event::listen(QueryExecuted::class, function (QueryExecuted $event) {
            if (str_starts_with(strtolower($event->sql), 'delete from `recurrence_groups`')) {
                throw new RuntimeException('Injected group failure');
            }
        });
    }
    try {
        if ($fail) {
            expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]))->toThrow(ValidationException::class);
        } else {
            app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]);
        }
    } finally {
        Event::forget(QueryExecuted::class);
    }
    if ($fail) {
        $this->assertModelExists($vendor);
        $this->assertModelExists($child);
        $this->assertModelExists($group);
    } else {
        $this->assertModelMissing($vendor);
        $this->assertModelMissing($child);
        $this->assertModelMissing($group);
    }
    $this->assertModelExists($unrelated);
})->with([false, true]);

test('Vendor deletion refuses both directions of corrupt group ownership', function (bool $foreignChild) {
    [$user,$wedding,$vendor] = vendorDeletionContext();
    $foreignWedding = Wedding::factory()->create();
    $group = RecurrenceGroup::factory()->for($foreignChild ? $wedding : $foreignWedding)->create();
    $linked = Appointment::factory()->inGroup($group, 1)->for($wedding)->for($vendor)->create();
    if ($foreignChild) {
        $foreign = Appointment::factory()->inGroup($group, 2)->create(['wedding_id' => $foreignWedding->id]);
    }
    expect(fn () => app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]))->toThrow(ValidationException::class);
    $this->assertModelExists($linked);
    $this->assertModelExists($vendor);
    $this->assertModelExists($group);
})->with([false, true]);
