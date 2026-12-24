<?php

use App\Actions\BudgetCategories\DeleteBudgetCategory;
use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{User, Wedding} */
function vendorCategoryContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

test('Vendor creates shared inline categories on create and update without automatic Budgets', function () {
    [$user, $wedding] = vendorCategoryContext();
    $vendor = app(CreateWeddingVendor::class)->handle($user, $wedding, ['vendor_name' => 'Vendor', 'custom_category_name' => "\u{00a0}Transportasi\u{3000}"]);
    expect($vendor->budgetCategory->name)->toBe('Transportasi');
    expect($vendor->budgetCategory->wedding_id)->toBe($wedding->id);
    $vendor = app(UpdateWeddingVendor::class)->handle($user, $vendor, ['custom_category_name' => 'Tenda']);
    expect($vendor->budgetCategory->name)->toBe('Tenda');
    $this->assertDatabaseCount('budgets', 0);
    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->has('availableCategories', 2));
});

test('inline category and Vendor roll back together on failed create or update', function (bool $updating) {
    [$user, $wedding] = vendorCategoryContext();
    $vendor = $updating ? WeddingVendor::factory()->for($wedding)->create() : null;
    $before = BudgetCategory::query()->count();
    $event = 'eloquent.saving: '.WeddingVendor::class;
    Event::listen($event, fn () => throw new RuntimeException('injected persistence failure'));
    try {
        expect(fn () => $updating
            ? app(UpdateWeddingVendor::class)->handle($user, $vendor, ['custom_category_name' => 'Rollback category'])
            : app(CreateWeddingVendor::class)->handle($user, $wedding, ['vendor_name' => 'Vendor', 'custom_category_name' => 'Rollback category']))->toThrow(RuntimeException::class);
    } finally {
        Event::forget($event);
    }
    $this->assertDatabaseCount('budget_categories', $before);
    $this->assertDatabaseCount('wedding_vendors', $updating ? 1 : 0);
    if ($vendor !== null) {
        expect($vendor->fresh()->budget_category_id)->toBe($vendor->budget_category_id);
    }
})->with(['create' => [false], 'update' => [true]]);

test('category deletion refuses any Vendor reference including foreign corruption and disables its capability', function (bool $foreign) {
    [$user, $wedding] = vendorCategoryContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $vendor = WeddingVendor::factory()->for($foreign ? Wedding::factory()->create() : $wedding)->for($category)->create();

    expect(fn () => app(DeleteBudgetCategory::class)->handle($user, $category))->toThrow(ValidationException::class);

    $this->assertModelExists($category);
    $this->assertModelExists($vendor);
    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('availableCategories.0.permissions.delete', false));
})->with(['same Wedding' => [false], 'corrupt foreign reference' => [true]]);

test('Vendor category selection rejects foreign scope conflicting input and duplicate shared names', function () {
    [$user, $wedding] = vendorCategoryContext();
    $global = BudgetCategory::factory()->create(['name' => 'Venue']);
    $foreign = BudgetCategory::factory()->custom(Wedding::factory()->create())->create();
    $this->actingAs($user)->post(route('weddings.vendors.store', $wedding), ['expected_cycle' => '1', 'vendor_name' => 'Vendor', 'budget_category_id' => $foreign->id])->assertSessionHasErrors('budget_category_id');
    $this->post(route('weddings.vendors.store', $wedding), ['expected_cycle' => '1', 'vendor_name' => 'Vendor', 'budget_category_id' => $global->id, 'custom_category_name' => 'Both'])->assertSessionHasErrors();
    $this->post(route('weddings.vendors.store', $wedding), ['expected_cycle' => '1', 'vendor_name' => 'Vendor', 'custom_category_name' => 'Venue'])->assertSessionHasErrors('custom_category_name');
    $this->assertDatabaseCount('wedding_vendors', 0);
    $allowed = app(CreateWeddingVendor::class)->handle($user, $wedding, ['vendor_name' => 'Vendor', 'custom_category_name' => 'venue']);
    expect($allowed->budgetCategory->name)->toBe('venue');
});
