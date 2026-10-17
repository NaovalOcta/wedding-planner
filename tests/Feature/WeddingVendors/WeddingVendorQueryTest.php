<?php

use App\Actions\WeddingVendors\ListWeddingVendors;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @return array{User, Wedding} */
function vendorQueryContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

test('search matches each approved text field case insensitively within the authorized Wedding', function (string $field) {
    [$user, $wedding] = vendorQueryContext();
    $category = BudgetCategory::factory()->custom($wedding)->create(['name' => $field === 'category' ? 'NeEdLe Category' : 'Other']);
    $data = ['vendor_name' => 'Other vendor', 'phone_number' => '08123', 'email' => 'other@example.test'];
    if ($field !== 'category') {
        $data[$field] = $field === 'email' ? 'needle@example.test' : 'NeEdLe';
    }
    $vendor = WeddingVendor::factory()->for($wedding)->for($category)->create($data);
    WeddingVendor::factory()->for($wedding)->create(['vendor_name' => 'No match']);
    WeddingVendor::factory()->create(['vendor_name' => 'needle']);

    $result = app(ListWeddingVendors::class)->handle($user, $wedding, ['q' => ' needle ']);

    expect($result->getCollection()->modelKeys())->toBe([$vendor->id]);
    expect(app(ListWeddingVendors::class)->handle($user, $wedding, ['q' => 'absent'])->total())->toBe(0);
})->with(['vendor_name', 'category', 'contact_person', 'phone_number', 'email', 'notes']);

test('category booking and priority filters combine with grouped search using AND', function () {
    [$user, $wedding] = vendorQueryContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $target = WeddingVendor::factory()->for($wedding)->for($category)->create(['vendor_name' => 'Melati', 'booking_status' => 'booked', 'priority' => 'high']);
    WeddingVendor::factory()->for($wedding)->for($category)->create(['vendor_name' => 'Melati', 'booking_status' => 'cancelled', 'priority' => 'high']);
    WeddingVendor::factory()->for($wedding)->create(['vendor_name' => 'Melati', 'booking_status' => 'booked', 'priority' => 'high']);

    $result = app(ListWeddingVendors::class)->handle($user, $wedding, ['q' => 'Melati', 'budget_category_id' => $category->id, 'booking_status' => 'booked', 'priority' => 'high']);

    expect($result->getCollection()->modelKeys())->toBe([$target->id]);
});

test('all approved sort keys use domain numeric or lexical ordering with matching id direction', function (string $sort, string $direction) {
    [$user, $wedding] = vendorQueryContext();
    $lowCategory = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Alpha']);
    $highCategory = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Zulu']);
    $low = WeddingVendor::factory()->for($wedding)->for($lowCategory)->create(['vendor_name' => 'Alpha', 'contact_person' => 'Alpha',
        'phone_number' => '02', 'email' => 'a@example.test', 'agreed_price' => 2, 'booking_status' => 'not_booked', 'priority' => 'low',
        'created_at' => '2027-01-01 00:00:00', 'updated_at' => '2027-01-01 00:00:00']);
    $high = WeddingVendor::factory()->for($wedding)->for($highCategory)->create(['vendor_name' => 'Zulu', 'contact_person' => 'Zulu',
        'phone_number' => '10', 'email' => 'z@example.test', 'agreed_price' => 10, 'booking_status' => 'cancelled', 'priority' => 'urgent',
        'created_at' => '2027-01-02 00:00:00', 'updated_at' => '2027-01-02 00:00:00']);

    $result = app(ListWeddingVendors::class)->handle($user, $wedding, ['sort' => $sort, 'direction' => $direction]);

    expect($result->getCollection()->modelKeys())->toBe($direction === 'asc' ? [$low->id, $high->id] : [$high->id, $low->id]);
})->with(['vendor_name', 'category', 'booking_status', 'priority', 'agreed_price', 'contact_person', 'phone_number', 'email', 'created_at', 'updated_at'])->with(['asc', 'desc']);

test('nullable price and contact sort values remain last in both directions', function (string $field, string $direction) {
    [$user, $wedding] = vendorQueryContext();
    $null = WeddingVendor::factory()->for($wedding)->create();
    $valued = WeddingVendor::factory()->for($wedding)->create([$field => $field === 'agreed_price' ? '0' : 'alpha']);

    expect(app(ListWeddingVendors::class)->handle($user, $wedding, ['sort' => $field, 'direction' => $direction])->getCollection()->modelKeys())->toBe([$valued->id, $null->id]);
})->with(['agreed_price', 'contact_person', 'phone_number', 'email'])->with(['asc', 'desc']);

test('default pagination uses timestamp then descending id without duplicates and supports bounded sizes', function () {
    [$user, $wedding] = vendorQueryContext();
    $vendors = WeddingVendor::factory()->count(31)->for($wedding)->create(['created_at' => '2027-01-01 00:00:00']);
    WeddingVendor::factory()->count(2)->create();
    $list = app(ListWeddingVendors::class);
    $first = $list->handle($user, $wedding, []);
    $second = $list->handle($user, $wedding, ['page' => 2]);
    expect($first->perPage())->toBe(15);
    expect($first->total())->toBe(31);
    expect([...$first->getCollection()->modelKeys(), ...$second->getCollection()->modelKeys()])->toBe(array_slice(array_reverse($vendors->modelKeys()), 0, 30));
    foreach ([30, 50, 100] as $size) {
        expect($list->handle($user, $wedding, ['per_page' => $size])->perPage())->toBe($size);
    }
    expect($list->handle($user, $wedding, ['page' => 10])->count())->toBe(0);
});

test('query rejects unsupported sort payment authority and pagination inputs', function (string $field, mixed $value) {
    [$user, $wedding] = vendorQueryContext();
    expect(fn () => app(ListWeddingVendors::class)->handle($user, $wedding, [$field => $value]))->toThrow(ValidationException::class);
    $this->actingAs($user)->getJson(route('weddings.vendors.index', ['wedding' => $wedding, $field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'notes sorting' => ['sort', 'notes'], 'payment sorting' => ['sort', 'payment_status'], 'SQL sort' => ['sort', 'id desc; drop table users'],
    'invalid direction' => ['direction', 'desc, id'], 'invalid page' => ['page', 0], 'negative page' => ['page', -1],
    'unbounded page size' => ['per_page', 101], 'unsupported page size' => ['per_page', 16],
    'booking' => ['booking_status', 'unknown'], 'priority' => ['priority', 'normal'], 'long query' => ['q', str_repeat('a', 256)],
    'role' => ['role', 'owner'], 'payment filter' => ['payment_status', 'paid'], 'action' => ['action', 'delete'],
]);

test('literal wildcard escape Unicode and SQL like search values never widen Wedding scope', function (string $term) {
    [$user, $wedding] = vendorQueryContext();
    $target = WeddingVendor::factory()->for($wedding)->create(['vendor_name' => 'Prefix '.$term.' suffix']);
    WeddingVendor::factory()->for($wedding)->create(['vendor_name' => 'Any other row']);
    WeddingVendor::factory()->create(['vendor_name' => 'Prefix '.$term.' suffix']);

    expect(app(ListWeddingVendors::class)->handle($user, $wedding, ['q' => $term])->getCollection()->modelKeys())->toBe([$target->id]);
})->with(['%', '_', '!', '\\', "\u{65e5}\u{672c}", "' OR 1=1 --"]);

test('query excludes corrupt foreign categories and rejects foreign category filters', function () {
    [$user, $wedding] = vendorQueryContext();
    $foreign = BudgetCategory::factory()->custom(Wedding::factory()->create())->create(['name' => 'Private']);
    WeddingVendor::factory()->for($wedding)->for($foreign)->create(['vendor_name' => 'Hidden']);
    expect(app(ListWeddingVendors::class)->handle($user, $wedding, [])->total())->toBe(0);
    expect(fn () => app(ListWeddingVendors::class)->handle($user, $wedding, ['budget_category_id' => $foreign->id]))->toThrow(ValidationException::class);
});

test('eager loaded category query count stays bounded as page size grows', function () {
    [$user, $wedding] = vendorQueryContext();
    WeddingVendor::factory()->count(35)->for($wedding)->create();
    DB::enableQueryLog();
    try {
        DB::flushQueryLog();
        $page = app(ListWeddingVendors::class)->handle($user, $wedding, ['per_page' => 15]);
        foreach ($page as $vendor) {
            $vendor->budgetCategory->name;
        }
        $small = count(DB::getQueryLog());
        DB::flushQueryLog();
        $page = app(ListWeddingVendors::class)->handle($user, $wedding, ['per_page' => 50]);
        foreach ($page as $vendor) {
            $vendor->budgetCategory->name;
        }
        expect(count(DB::getQueryLog()))->toBe($small)->toBeLessThanOrEqual(6);
    } finally {
        DB::disableQueryLog();
    }
});

test('huge positive page numbers return empty data with correct totals for listing and selector', function () {
    [$user, $wedding] = vendorQueryContext();
    WeddingVendor::factory()->for($wedding)->create();
    $list = app(ListWeddingVendors::class);
    $main = $list->handle($user, $wedding, ['page' => PHP_INT_MAX, 'per_page' => 100]);
    expect($main->count())->toBe(0);
    expect($main->total())->toBe(1);
    expect($main->currentPage())->toBe(PHP_INT_MAX);
    $selector = $list->selector($user, $wedding, ['vendor_page' => PHP_INT_MAX, 'vendor_per_page' => 50]);
    expect($selector->count())->toBe(0);
    expect($selector->total())->toBe(1);
});
