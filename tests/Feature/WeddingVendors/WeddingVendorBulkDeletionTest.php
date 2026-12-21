<?php

use App\Actions\WeddingVendors\BuildWeddingVendorDeletionFingerprints;
use App\Actions\WeddingVendors\DeleteWeddingVendors;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

function vendorBulkContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

test('bulk deletion accepts up to fifty exact identifiers in one atomic request', function (int $count) {
    [$user, $wedding] = vendorBulkContext();
    $vendors = WeddingVendor::factory()->count($count)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->for($vendors->first())->create(['paid_amount' => '0']);
    $before = $expense->fresh()->getAttributes();
    $appointment = Appointment::factory()->for($wedding)->for($vendors->last())->create();
    $fingerprints = app(BuildWeddingVendorDeletionFingerprints::class)->handle($wedding, $vendors->fresh());

    $this->actingAs($user)->deleteJson(route('weddings.vendors.bulk-destroy', $wedding), ['expected_cycle' => '1',
        'ids' => $vendors->map(fn ($vendor) => (string) $vendor->id)->all(),
        'deletion_fingerprints' => $fingerprints, 'confirmed' => true,
    ])->assertRedirect(route('weddings.vendors.index', $wedding));

    $this->assertDatabaseCount('wedding_vendors', 0);
    $this->assertModelMissing($appointment);
    expect($expense->fresh()->getAttributes())->toBe([...$before, 'wedding_vendor_id' => null]);
})->with([1, 50]);

test('bulk boundary rejects invalid targets and confirmation without deleting a valid target', function (array $body, string $error) {
    [$user, $wedding] = vendorBulkContext();
    $vendor = WeddingVendor::factory()->for($wedding)->create();

    $this->actingAs($user)->deleteJson(route('weddings.vendors.bulk-destroy', $wedding), [...$body, 'expected_cycle' => '1'])
        ->assertUnprocessable()->assertJsonValidationErrors($error);
    expect(fn () => app(DeleteWeddingVendors::class)->handle($user, $wedding, $body))->toThrow(ValidationException::class);
    $this->assertModelExists($vendor);
})->with([
    'empty' => [['ids' => [], 'confirmed' => true], 'ids'],
    'fifty one' => [['ids' => array_map(strval(...), range(1, 51)), 'confirmed' => true], 'ids'],
    'duplicate' => [['ids' => ['1', '1'], 'confirmed' => true], 'ids.0'],
    'number' => [['ids' => [1], 'confirmed' => true], 'ids.0'],
    'float' => [['ids' => [1.5], 'confirmed' => true], 'ids.0'],
    'boolean identifier' => [['ids' => [true], 'confirmed' => true], 'ids.0'],
    'zero' => [['ids' => ['0'], 'confirmed' => true], 'ids.0'],
    'negative' => [['ids' => ['-1'], 'confirmed' => true], 'ids.0'],
    'raw whitespace' => [['ids' => [' 1 '], 'confirmed' => true], 'ids.0'],
    'leading zero' => [['ids' => ['01'], 'confirmed' => true], 'ids.0'],
    'overflow' => [['ids' => ['9223372036854775808'], 'confirmed' => true], 'ids.0'],
    'exponent' => [['ids' => ['1e2'], 'confirmed' => true], 'ids.0'],
    'not list' => [['ids' => ['vendor' => '1'], 'confirmed' => true], 'ids'],
    'numeric object' => [['ids' => (object) ['0' => '1'], 'confirmed' => true], 'ids'],
    'string confirmation' => [['ids' => ['1'], 'confirmed' => '1'], 'confirmed'],
    'integer confirmation' => [['ids' => ['1'], 'confirmed' => 1], 'confirmed'],
    'false confirmation' => [['ids' => ['1'], 'confirmed' => false], 'confirmed'],
    'missing confirmation' => [['ids' => ['1']], 'confirmed'],
    'authority' => [['ids' => ['1'], 'confirmed' => true, 'role' => 'owner'], 'role'],
    'unknown metadata' => [['ids' => ['1'], 'confirmed' => true, 'return_to' => '/elsewhere'], 'return_to'],
]);

test('mixed foreign or missing bulk targets disclose no subset and preserve every target', function () {
    [$user, $wedding] = vendorBulkContext();
    $local = WeddingVendor::factory()->for($wedding)->create();
    $foreign = WeddingVendor::factory()->create();
    $localFingerprint = app(BuildWeddingVendorDeletionFingerprints::class)->handle(
        $wedding,
        new Collection([$local]),
    )[(string) $local->id];

    $this->actingAs($user)->deleteJson(route('weddings.vendors.bulk-destroy', $wedding), [
        'expected_cycle' => '1',
        'ids' => [(string) $local->id, (string) $foreign->id],
        'deletion_fingerprints' => [
            (string) $local->id => $localFingerprint,
            (string) $foreign->id => str_repeat('b', 64),
        ],
        'confirmed' => true,
    ])
        ->assertUnprocessable()->assertJsonValidationErrors('ids');

    $this->assertModelExists($local);
    $this->assertModelExists($foreign);
});

test('later target failure rolls back every earlier bulk dependency write', function () {
    [$user, $wedding] = vendorBulkContext();
    $vendors = WeddingVendor::factory()->count(2)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->for($vendors->first())->create();
    $appointment = Appointment::factory()->for($wedding)->for($vendors->last())->create();
    $deletes = 0;
    Event::listen(QueryExecuted::class, function (QueryExecuted $event) use (&$deletes) {
        if (str_starts_with(strtolower($event->sql), 'delete from `wedding_vendors`') && ++$deletes === 2) {
            throw new RuntimeException('Injected later target failure');
        }
    });
    try {
        expect(fn () => app(DeleteWeddingVendors::class)->handle($user, $wedding, ['ids' => $vendors->map(fn ($vendor) => (string) $vendor->id)->all(), 'confirmed' => true]))->toThrow(ValidationException::class);
    } finally {
        Event::forget(QueryExecuted::class);
    }
    $this->assertDatabaseCount('wedding_vendors', 2);
    $this->assertModelExists($appointment);
    expect($expense->fresh()->wedding_vendor_id)->toBe($vendors->first()->id);
});

test('bulk deletion cleans a shared recurrence group only after all selected children are removed', function (bool $keepSibling) {
    [$user, $wedding] = vendorBulkContext();
    $vendors = WeddingVendor::factory()->count(2)->for($wedding)->create();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    foreach ($vendors as $index => $vendor) {
        Appointment::factory()->for($wedding)->for($vendor)->create(['recurrence_group_id' => $group->id, 'recurrence_sequence' => $index + 1]);
    }
    $sibling = $keepSibling ? Appointment::factory()->for($wedding)->create(['recurrence_group_id' => $group->id, 'recurrence_sequence' => 3]) : null;
    $before = $group->fresh()->getAttributes();

    app(DeleteWeddingVendors::class)->handle($user, $wedding, ['ids' => $vendors->map(fn ($vendor) => (string) $vendor->id)->all(), 'confirmed' => true]);

    $this->assertDatabaseCount('wedding_vendors', 0);
    $this->assertDatabaseCount('appointments', $keepSibling ? 1 : 0);
    if ($keepSibling) {
        $this->assertModelExists($sibling);
        expect($group->fresh()->getAttributes())->toBe($before);
    } else {
        $this->assertModelMissing($group);
    }
})->with(['unselected sibling' => [true], 'empty group' => [false]]);

test('fifty targets with high dependency fan out preserve every Expense attribute except the Vendor link', function () {
    [$user, $wedding] = vendorBulkContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $vendors = WeddingVendor::factory()->count(50)->for($wedding)->for($category)->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create();
    Expense::factory()->count(1000)->for($budget)->sequence(fn ($sequence) => [
        'wedding_vendor_id' => $vendors[$sequence->index % 50]->id, 'vendor_name' => 'Historical fan out', 'amount' => '999999999999999', 'paid_amount' => '0',
    ])->create();
    Appointment::factory()->count(100)->for($wedding)->sequence(fn ($sequence) => ['wedding_vendor_id' => $vendors[$sequence->index % 50]->id])->create();
    $before = Expense::query()->orderBy('id')->get()->map(fn (Expense $expense): array => [...$expense->getAttributes(), 'wedding_vendor_id' => null])->all();

    app(DeleteWeddingVendors::class)->handle($user, $wedding, ['ids' => $vendors->map(fn ($vendor) => (string) $vendor->id)->all(), 'confirmed' => true]);

    $this->assertDatabaseCount('wedding_vendors', 0);
    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('expenses', 1000);
    $this->assertModelExists($budget);
    expect(Expense::query()->orderBy('id')->get()->map(fn (Expense $expense): array => $expense->getAttributes())->all())->toBe($before);
});

test('exhausted bulk transaction retries roll back every dependency and target', function () {
    DB::rollBack();
    [$user, $wedding] = vendorBulkContext();
    $vendors = WeddingVendor::factory()->count(2)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->for($vendors->first())->create();
    $appointment = Appointment::factory()->for($wedding)->for($vendors->first())->create();
    $categoryIds = [...$vendors->pluck('budget_category_id')->all(), $budget->budget_category_id];
    $attempts = 0;
    Event::listen(QueryExecuted::class, function (QueryExecuted $event) use (&$attempts): void {
        if (str_starts_with(strtolower($event->sql), 'delete from `wedding_vendors`')) {
            $attempts++;
            $failure = new PDOException('Deadlock found when trying to get lock; try restarting transaction', 40001);
            $failure->errorInfo = ['40001', 1213, 'Injected retry exhaustion'];
            throw new QueryException('mysql', $event->sql, $event->bindings, $failure);
        }
    });
    try {
        expect(fn () => app(DeleteWeddingVendors::class)->handle($user, $wedding, ['ids' => $vendors->map(fn ($vendor) => (string) $vendor->id)->all(), 'confirmed' => true]))->toThrow(ValidationException::class);
        expect($attempts)->toBe(3);
        $this->assertDatabaseCount('wedding_vendors', 2);
        $this->assertModelExists($appointment);
        expect($expense->fresh()->wedding_vendor_id)->toBe($vendors->first()->id);
    } finally {
        Event::forget(QueryExecuted::class);
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $expense->delete();
        $appointment->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        $budget->delete();
        BudgetCategory::query()->whereKey($categoryIds)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
});
