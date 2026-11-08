<?php

use App\Actions\Appointments\UpdateAppointment;
use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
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
