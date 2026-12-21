<?php

use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Database\Seeders\BudgetCategorySeeder;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{User, Wedding} */
function vendorManagementContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

test('Owner creates name only vendor using global Venue and server defaults', function () {
    [$user, $wedding] = vendorManagementContext();
    $this->seed(BudgetCategorySeeder::class);
    $venue = BudgetCategory::query()->whereNull('wedding_id')->where('name', 'Venue')->sole();
    BudgetCategory::factory()->custom($wedding)->create(['name' => 'Venue']);

    $response = $this->actingAs($user)->post(route('weddings.vendors.store', $wedding), ['expected_cycle' => '1', 'vendor_name' => "\u{00a0}Gedung Melati\u{3000}"]);

    $vendor = $wedding->weddingVendors()->sole();
    $response->assertRedirect(route('weddings.vendors.index', $wedding));
    $this->assertDatabaseHas('wedding_vendors', ['id' => $vendor->id, 'vendor_name' => 'Gedung Melati',
        'budget_category_id' => $venue->id, 'booking_status' => 'not_booked', 'priority' => 'low', 'payment_status' => 'unpaid',
        'agreed_price' => null, 'contact_person' => null, 'phone_number' => null, 'email' => null, 'notes' => null]);
    $this->assertDatabaseCount('budgets', 0);
    $this->assertDatabaseCount('expenses', 0);
});

test('full Unicode vendor creation and partial updates preserve exact price and historical payment', function () {
    [$user, $wedding] = vendorManagementContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $data = ['vendor_name' => "Melati \u{65e5}\u{672c}", 'budget_category_id' => $category->id, 'booking_status' => 'booked',
        'priority' => 'urgent', 'contact_person' => 'Naufal', 'phone_number' => '+628123', 'email' => 'vendor@example.test',
        'agreed_price' => '999999999999999', 'budget_id' => (string) $budget->id, 'notes' => 'Catatan'];
    $vendor = app(CreateWeddingVendor::class)->handle($user, $wedding, $data);
    WeddingVendor::query()->whereKey($vendor->id)->update(['payment_status' => 'legacy-paid', 'notes' => 'Latest']);

    app(UpdateWeddingVendor::class)->handle($user, $vendor, ['vendor_name' => 'Renamed']);

    $this->assertDatabaseHas('wedding_vendors', ['id' => $vendor->id, 'vendor_name' => 'Renamed', 'notes' => 'Latest',
        'budget_category_id' => $category->id, 'booking_status' => 'booked', 'priority' => 'urgent',
        'payment_status' => 'legacy-paid', 'agreed_price' => '999999999999999']);
    $this->actingAs($user)->patch(route('weddings.vendors.update', [$wedding, $vendor]), ['expected_cycle' => '1',
        'contact_person' => null, 'phone_number' => null, 'email' => null, 'notes' => null,
    ])->assertSessionHasNoErrors()->assertRedirect(route('weddings.vendors.index', $wedding));
    $this->assertDatabaseHas('wedding_vendors', ['id' => $vendor->id, 'agreed_price' => '999999999999999', 'notes' => null, 'priority' => 'urgent']);
    $this->get(route('weddings.vendors.index', ['wedding' => $wedding, 'q' => 'Renamed']))->assertInertia(fn (Assert $page) => $page
        ->component('wedding-vendors/index')->where('vendors.data.0.id', (string) $vendor->id)->where('vendors.data.0.agreed_price', '999999999999999')
        ->missing('vendors.data.0.payment_status')->missing('vendors.data.0.marketplace_vendor_reference'));
    $this->assertDatabaseCount('budgets', 1);
    $this->assertDatabaseCount('expenses', 1);
    $this->assertDatabaseHas('expenses', ['canonical_vendor_id' => $vendor->id, 'wedding_vendor_id' => $vendor->id, 'source' => 'vendor_agreement']);
});

test('missing global Venue refuses name only creation without falling back to a custom category', function () {
    [$user, $wedding] = vendorManagementContext();
    BudgetCategory::factory()->custom($wedding)->create(['name' => 'Venue']);

    $this->actingAs($user)->post(route('weddings.vendors.store', $wedding), ['expected_cycle' => '1', 'vendor_name' => 'Vendor'])
        ->assertSessionHasErrors('budget_category_id');

    $this->assertDatabaseCount('wedding_vendors', 0);
});
