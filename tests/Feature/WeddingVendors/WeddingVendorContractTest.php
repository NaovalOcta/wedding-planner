<?php

use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{User, Wedding} */
function vendorContractContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

test('listing exposes bounded paginator exact money shared categories defaults and minimal permissions', function () {
    [$user, $wedding] = vendorContractContext();
    $custom = BudgetCategory::factory()->custom($wedding)->create(['name' => 'AAA Custom']);
    $venue = BudgetCategory::factory()->create(['name' => 'Venue']);
    $vendor = WeddingVendor::factory()->for($wedding)->for($custom)->create(['vendor_name' => 'Melati', 'agreed_price' => '999999999999999']);

    $this->actingAs($user)->get(route('weddings.vendors.index', ['wedding' => $wedding, 'q' => ' Melati ', 'per_page' => 30]))->assertInertia(fn (Assert $page) => $page
        ->component('wedding-vendors/index', false)->where('weddingId', $wedding->id)->has('vendors.data', 1)
        ->where('vendors.data.0.agreed_price', '999999999999999')->where('vendors.meta.per_page', 30)
        ->where('vendors.meta.total', 1)->has('vendors.links')->where('filters.q', 'Melati')
        ->where('availableCategories.0.id', $venue->id)->where('availableCategories.0.permissions.delete', false)
        ->where('availableCategories.1.id', $custom->id)->where('availableCategories.1.permissions.delete', false)
        ->where('defaults.budget_category_id', $venue->id)->where('defaults.booking_status', 'not_booked')->where('defaults.priority', 'low')
        ->where('permissions.create', true)->where('vendors.data.0.permissions.delete', true)
        ->missing('vendors.data.0.payment_status')->missing('vendors.data.0.marketplace_vendor_reference')
        ->missing('vendors.data.0.wedding_id')->missing('availableCategories.0.category_scope_id'));
    $this->get(route('weddings.budgets.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('availableCategories.0.id', (string) $venue->id)->where('availableCategories.1.id', (string) $custom->id));
    $this->get(route('weddings.vendors.show', [$wedding, $vendor]))->assertInertia(fn (Assert $page) => $page
        ->component('wedding-vendors/show', false)->where('vendor.agreed_price', '999999999999999')->missing('deleteImpact'));
});

test('invalid GET query redirects to a valid canonical subset with errors and no loop', function () {
    [$user, $wedding] = vendorContractContext();
    $valid = route('weddings.vendors.index', ['wedding' => $wedding, 'priority' => 'high', 'per_page' => 30]);
    $this->actingAs($user)->from(route('weddings.vendors.index', ['wedding' => $wedding, 'sort' => 'notes']))
        ->get(route('weddings.vendors.index', ['wedding' => $wedding, 'sort' => 'notes', 'priority' => 'high', 'per_page' => 30]))
        ->assertSessionHasErrors('sort')->assertRedirect($valid);
    $this->get($valid)->assertOk();
});

test('Expense selector is optional bounded Wedding scoped and readable by contextual Members', function () {
    [$owner, $wedding] = vendorContractContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    WeddingVendor::factory()->count(60)->for($wedding)->sequence(['booking_status' => 'not_booked'], ['booking_status' => 'booked'], ['booking_status' => 'cancelled'])->create(['vendor_name' => 'Local Vendor']);
    $foreign = WeddingVendor::factory()->create(['vendor_name' => 'Local Vendor foreign']);
    $target = $wedding->weddingVendors()->orderBy('id')->firstOrFail();
    WeddingVendor::query()->whereKey($target->id)->update(['vendor_name' => 'Needle selector']);
    $url = route('weddings.budgets.show', [$wedding, $budget]);
    $initial = $this->actingAs($member)->get($url);
    $initial->assertInertia(fn (Assert $page) => $page->component('project/budget/budget-manage')->missing('vendorSelector'));

    $response = $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => $initial->viewData('page')['version'], 'X-Inertia-Partial-Component' => 'project/budget/budget-manage', 'X-Inertia-Partial-Data' => 'vendorSelector']);

    $response->assertOk()->assertJsonCount(20, 'props.vendorSelector.data')->assertJsonPath('props.vendorSelector.meta.total', 60);
    $rows = $response->json('props.vendorSelector.data');
    expect(array_column($rows, 'id'))->not->toContain((string) $foreign->id);
    expect(array_unique(array_column($rows, 'booking_status')))->toHaveCount(3);
    expect(array_keys($rows[0]))->toBe(['id', 'vendor_name', 'budget_category', 'booking_status', 'priority']);
    $this->get(route('weddings.budgets.show', ['wedding' => $wedding, 'budget' => $budget, 'vendor_q' => 'Needle', 'vendor_page' => 1, 'vendor_per_page' => 50]), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => $initial->viewData('page')['version'], 'X-Inertia-Partial-Component' => 'project/budget/budget-manage', 'X-Inertia-Partial-Data' => 'vendorSelector',
    ])->assertJsonCount(1, 'props.vendorSelector.data')->assertJsonPath('props.vendorSelector.data.0.id', (string) $target->id)->assertJsonPath('props.vendorSelector.meta.per_page', 50);

    $this->getJson(route('weddings.budgets.show', ['wedding' => $wedding, 'budget' => $budget, 'vendor_per_page' => 51]))
        ->assertUnprocessable()->assertJsonValidationErrors('vendor_per_page');
    $this->getJson(route('weddings.budgets.show', ['wedding' => $wedding, 'budget' => $budget, 'vendor_page' => 0]))
        ->assertUnprocessable()->assertJsonValidationErrors('vendor_page');
});

test('detail never exposes a corrupt foreign category through a same Wedding Vendor', function () {
    [$user, $wedding] = vendorContractContext();
    $foreign = BudgetCategory::factory()->custom(Wedding::factory()->create())->create();
    $vendor = WeddingVendor::factory()->for($wedding)->for($foreign)->create();
    $this->actingAs($user)->get(route('weddings.vendors.show', [$wedding, $vendor]))->assertNotFound();
});
