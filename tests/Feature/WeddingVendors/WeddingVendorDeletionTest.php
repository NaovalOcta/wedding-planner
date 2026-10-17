<?php

use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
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
    $appointments = collect(['upcoming', 'completed', 'cancelled', 'legacy'])->map(fn ($status) => Appointment::factory()->for($wedding)->for($vendor)->create(['status' => $status]));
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
