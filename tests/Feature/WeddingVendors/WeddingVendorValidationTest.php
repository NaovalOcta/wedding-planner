<?php

use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Validation\ValidationException;

/** @return array{User, Wedding, BudgetCategory} */
function vendorValidationContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding, BudgetCategory::factory()->create(['name' => 'Venue'])];
}

test('Request and Action reject invalid Vendor values without persistence or numeric rounding', function (string $field, mixed $value) {
    [$user, $wedding, $category] = vendorValidationContext();
    $data = ['expected_cycle' => '1', 'vendor_name' => 'Vendor', 'budget_category_id' => $category->id, $field => $value];

    try {
        app(CreateWeddingVendor::class)->handle($user, $wedding, $data);
        $this->fail('Direct Action accepted invalid '.$field);
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
    $this->actingAs($user)->json('POST', route('weddings.vendors.store', $wedding), $data, [], JSON_PRESERVE_ZERO_FRACTION)
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('wedding_vendors', 0);
})->with([
    'negative money' => ['agreed_price', -1], 'negative string' => ['agreed_price', '-1'],
    'fraction' => ['agreed_price', '1.5'], 'decimal zero' => ['agreed_price', '1.0'],
    'float' => ['agreed_price', 1.0], 'exponent' => ['agreed_price', '1e5'],
    'overflow' => ['agreed_price', '1000000000000000'], 'nonnumeric' => ['agreed_price', 'abc'],
    'boolean money' => ['agreed_price', true], 'array money' => ['agreed_price', []],
    'blank name' => ['vendor_name', "\u{00a0}\u{3000}"], 'null name' => ['vendor_name', null],
    'oversized name' => ['vendor_name', str_repeat('a', 256)], 'array name' => ['vendor_name', []],
    'null booking' => ['booking_status', null], 'unknown booking' => ['booking_status', 'paid'],
    'array booking' => ['booking_status', []], 'numeric booking' => ['booking_status', 1],
    'null priority' => ['priority', null], 'unknown priority' => ['priority', 'normal'],
    'invalid email' => ['email', 'not-email'], 'oversized contact' => ['contact_person', str_repeat('a', 256)],
    'oversized phone' => ['phone_number', str_repeat('0', 256)], 'array notes' => ['notes', []],
    'oversized notes' => ['notes', str_repeat('a', 10001)],
]);

test('agreed price accepts exact nullable integer boundaries in Request and Action and exact DTO', function (mixed $price, ?string $stored) {
    [$user, $wedding, $category] = vendorValidationContext();
    $budget = Budget::factory()->for($wedding)->create();
    $data = ['expected_cycle' => '1', 'vendor_name' => 'Vendor', 'budget_category_id' => $category->id,
        'budget_id' => (string) $budget->id, 'agreed_price' => $price];
    $vendor = app(CreateWeddingVendor::class)->handle($user, $wedding, $data);
    expect($vendor->agreed_price)->toBe($stored);
    $this->actingAs($user)->json('POST', route('weddings.vendors.store', $wedding), $data, [], JSON_PRESERVE_ZERO_FRACTION)->assertRedirect();
    $this->assertDatabaseCount('wedding_vendors', 2);
    $this->get(route('weddings.vendors.index', ['wedding' => $wedding, 'sort' => 'created_at', 'direction' => 'asc']))->assertInertia(fn ($page) => $page
        ->component('wedding-vendors/index')->where('vendors.data.0.id', (string) $vendor->id)->where('vendors.data.0.agreed_price', $stored));
})->with(['null' => [null, null], 'integer zero' => [0, '0'], 'string zero' => ['0', '0'], 'one' => [1, '1'],
    'maximum' => ['999999999999999', '999999999999999']]);

test('every booking transition permits null optional fields without payment or finance synchronization', function (string $from, string $to) {
    [$user, $wedding] = vendorValidationContext();
    $vendor = WeddingVendor::factory()->for($wedding)->create(['booking_status' => $from, 'payment_status' => 'legacy']);
    $updated = app(UpdateWeddingVendor::class)->handle($user, $vendor, ['booking_status' => $to,
        'contact_person' => null, 'phone_number' => null, 'email' => null, 'notes' => null]);
    expect($updated->booking_status->value)->toBe($to);
    expect($updated->agreed_price)->toBeNull();
    expect($updated->payment_status)->toBe('legacy');
    $this->assertDatabaseCount('budgets', 0);
    $this->assertDatabaseCount('expenses', 0);
})->with(['not_booked', 'booked', 'cancelled'])->with(['not_booked', 'booked', 'cancelled']);

test('priority is manually writable without changing booking or inactive payment', function (string $priority) {
    [$user, $wedding] = vendorValidationContext();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $this->actingAs($user)->patch(route('weddings.vendors.update', [$wedding, $vendor]), ['expected_cycle' => '1', 'priority' => $priority])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('wedding_vendors', ['id' => $vendor->id, 'priority' => $priority, 'booking_status' => 'not_booked', 'payment_status' => 'unpaid']);
})->with(['low', 'medium', 'high', 'urgent']);

test('Request and direct Action reject authority payment and deferred fields including explicit null', function (string $field, mixed $value) {
    [$user, $wedding] = vendorValidationContext();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $data = ['expected_cycle' => '1', $field => $value, 'notes' => 'Must not persist'];
    expect(fn () => app(UpdateWeddingVendor::class)->handle($user, $vendor, $data))->toThrow(ValidationException::class);
    $this->actingAs($user)->patch(route('weddings.vendors.update', [$wedding, $vendor]), $data)->assertSessionHasErrors($field);
    expect($vendor->fresh()->notes)->toBeNull();
    expect($vendor->fresh()->payment_status)->toBe('unpaid');
})->with([
    'payment' => ['payment_status', 'paid'], 'default payment' => ['payment_status', 'unpaid'], 'null payment' => ['payment_status', null],
    'Wedding' => ['wedding_id', 999], 'owner' => ['owner_id', 999], 'member' => ['member_id', 999],
    'user' => ['user_id', 999], 'role' => ['role', 'owner'], 'scope' => ['category_scope_id', 0],
    'global flag' => ['is_system', true], 'predefined flag' => ['is_predefined', true],
    'legacy category' => ['vendor_category', 'Venue'], 'marketplace' => ['marketplace_vendor_reference', 'abc'],
    'deadline' => ['deadline', '2027-01-15'], 'vendor alias' => ['vendor_id', 999], 'parent Budget' => ['budget_id', 999],
]);
