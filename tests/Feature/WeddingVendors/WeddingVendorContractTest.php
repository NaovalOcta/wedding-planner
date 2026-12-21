<?php

use App\Actions\WeddingVendors\BuildWeddingVendorDeletionFingerprints;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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
        ->component('wedding-vendors/index')->where('weddingId', (string) $wedding->id)->has('vendors.data', 1)
        ->where('navigationContext.state', 'ready')->where('navigationContext.weddingId', (string) $wedding->id)
        ->where('vendors.data.0.agreed_price', '999999999999999')->where('vendors.meta.per_page', 30)
        ->where('vendors.meta.total', 1)->has('vendors.links')->where('filters.q', 'Melati')
        ->where('availableCategories.0.id', (string) $venue->id)->where('availableCategories.0.permissions.delete', false)
        ->where('availableCategories.1.id', (string) $custom->id)->where('availableCategories.1.permissions.delete', false)
        ->where('defaults.budget_category_id', (string) $venue->id)->where('defaults.booking_status', 'not_booked')->where('defaults.priority', 'low')
        ->where('permissions.create', true)->where('vendors.data.0.permissions.delete', true)
        ->has('vendors.data.0.deletion_fingerprint')
        ->where('vendors.data.0.financial_sync_state', 'pending_review')
        ->where('vendors.data.0.budget', null)
        ->where('vendors.data.0.obligation.eligible', false)
        ->where('vendors.data.0.obligation.fingerprint', null)
        ->missing('vendors.data.0.payment_status')->missing('vendors.data.0.marketplace_vendor_reference')
        ->missing('vendors.data.0.wedding_id')->missing('availableCategories.0.category_scope_id'));
    $this->get(route('weddings.budgets.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('availableCategories.0.id', (string) $venue->id)->where('availableCategories.1.id', (string) $custom->id));
    $this->get(route('weddings.vendors.show', [$wedding, $vendor]))->assertRedirect(route('weddings.vendors.index', $wedding));
    $this->head(route('weddings.vendors.show', [$wedding, $vendor]))->assertRedirect(route('weddings.vendors.index', $wedding));
});

test('invalid GET query redirects to a valid canonical subset with errors and no loop', function () {
    [$user, $wedding] = vendorContractContext();
    $valid = route('weddings.vendors.index', ['wedding' => $wedding, 'priority' => 'high', 'per_page' => 30]);
    $this->actingAs($user)->from(route('weddings.vendors.index', ['wedding' => $wedding, 'sort' => 'notes']))
        ->get(route('weddings.vendors.index', ['wedding' => $wedding, 'sort' => 'notes', 'priority' => 'high', 'per_page' => 30]))
        ->assertSessionHasErrors('sort')->assertRedirect($valid);
    $this->get($valid)->assertOk();
});

test('integer compatible category query is serialized as an exact canonical identifier', function () {
    [$user, $wedding] = vendorContractContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    WeddingVendor::factory()->for($wedding)->for($category)->create();

    $this->actingAs($user)->get(route('weddings.vendors.index', ['wedding' => $wedding, 'budget_category_id' => '+'.$category->id]))
        ->assertInertia(fn (Assert $page) => $page->component('wedding-vendors/index')
            ->where('filters.budget_category_id', (string) $category->id)->has('vendors.data', 1));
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

test('Vendor Budget selector is same-Wedding and ranks matching categories before pagination', function () {
    [$user, $wedding] = vendorContractContext();
    $preferredCategory = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Preferred']);
    $otherCategory = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Other']);
    $foreignWedding = Wedding::factory()->create();
    $foreignCategory = BudgetCategory::factory()->custom($foreignWedding)->create();

    Budget::factory()->for($wedding)->for($otherCategory)->create(['name' => 'A non-matching Budget']);
    foreach (range(1, 17) as $index) {
        Budget::factory()->for($wedding)->for($preferredCategory)->create([
            'name' => 'Z matching Budget '.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
        ]);
    }
    $foreignBudget = Budget::factory()->for($foreignWedding)->for($foreignCategory)->create([
        'name' => 'Foreign matching Budget',
    ]);
    $initial = $this->actingAs($user)->get(route('weddings.vendors.index', $wedding));
    $initial->assertInertia(fn (Assert $page) => $page->component('wedding-vendors/index')->missing('budgetSelector'));

    $response = $this->get(route('weddings.vendors.index', [
        'wedding' => $wedding,
        'budget_page' => 1,
        'budget_per_page' => 15,
        'budget_match_category_id' => (string) $preferredCategory->id,
    ]), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $initial->viewData('page')['version'],
        'X-Inertia-Partial-Component' => 'wedding-vendors/index',
        'X-Inertia-Partial-Data' => 'budgetSelector',
    ]);

    $response->assertOk()
        ->assertJsonCount(15, 'props.budgetSelector.data')
        ->assertJsonPath('props.budgetSelector.meta.total', 18)
        ->assertJsonPath('props.budgetSelector.data.0.name', 'Z matching Budget 01')
        ->assertJsonPath('props.budgetSelector.data.14.name', 'Z matching Budget 15');
    expect(array_column($response->json('props.budgetSelector.data'), 'id'))
        ->not->toContain((string) $foreignBudget->id);

    $this->get(route('weddings.vendors.index', [
        'wedding' => $wedding,
        'budget_page' => 2,
        'budget_per_page' => 15,
        'budget_match_category_id' => (string) $preferredCategory->id,
    ]), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $initial->viewData('page')['version'],
        'X-Inertia-Partial-Component' => 'wedding-vendors/index',
        'X-Inertia-Partial-Data' => 'budgetSelector',
    ])->assertOk()
        ->assertJsonCount(3, 'props.budgetSelector.data')
        ->assertJsonPath('props.budgetSelector.data.0.name', 'Z matching Budget 16')
        ->assertJsonPath('props.budgetSelector.data.2.name', 'A non-matching Budget');
});

test('detail never exposes a corrupt foreign category through a same Wedding Vendor', function () {
    [$user, $wedding] = vendorContractContext();
    $foreign = BudgetCategory::factory()->custom(Wedding::factory()->create())->create();
    $vendor = WeddingVendor::factory()->for($wedding)->for($foreign)->create();
    $this->actingAs($user)->get(route('weddings.vendors.show', [$wedding, $vendor]))->assertNotFound();
});

test('listing preserves adjacent identifiers above the JavaScript integer limit in raw JSON and scoped URLs', function () {
    [$user, $wedding] = vendorContractContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    foreach (['9007199254740992', '9007199254740993'] as $id) {
        WeddingVendor::factory()->for($wedding)->for($category)->create(['id' => $id]);
    }

    $initial = $this->actingAs($user)->get(route('weddings.vendors.index', $wedding));
    $response = $this->getJson(route('weddings.vendors.index', [
        'wedding' => $wedding, 'budget_category_id' => (string) $category->id,
    ]), ['X-Inertia' => 'true', 'X-Inertia-Version' => $initial->viewData('page')['version']]);

    $response->assertOk()->assertJsonPath('props.weddingId', (string) $wedding->id)
        ->assertJsonPath('props.filters.budget_category_id', (string) $category->id)
        ->assertJsonPath('props.defaults.budget_category_id', null)
        ->assertJsonPath('props.vendors.data.0.id', '9007199254740993')
        ->assertJsonPath('props.vendors.data.1.id', '9007199254740992');
    expect($response->getContent())->toContain('"id":"9007199254740993"', '"id":"9007199254740992"');
    $this->get(route('weddings.vendors.show', [$wedding, '9007199254740993']))->assertRedirect(route('weddings.vendors.index', $wedding));
    $foreign = Wedding::factory()->create();
    $this->get(route('weddings.vendors.show', [$foreign, '9007199254740993']))->assertNotFound();
});

test('create returns to the first Index page with validated query metadata outside the domain payload', function () {
    [$user, $wedding] = vendorContractContext();
    BudgetCategory::factory()->create(['name' => 'Venue']);

    $this->actingAs($user)->withHeader('X-WV-Index-Query', 'q=Needle&priority=high&per_page=30&page=9')
        ->post(route('weddings.vendors.store', $wedding), ['expected_cycle' => '1', 'vendor_name' => 'Outside filter'])
        ->assertSessionHasNoErrors()->assertRedirect(route('weddings.vendors.index', [
            'wedding' => $wedding, 'q' => 'Needle', 'priority' => 'high', 'per_page' => 30,
        ]));

    $this->assertDatabaseHas('wedding_vendors', ['wedding_id' => $wedding->id, 'vendor_name' => 'Outside filter']);
});

test('structurally untrusted return metadata falls back without rejecting a valid write', function (string $header) {
    [$user, $wedding] = vendorContractContext();
    $vendor = WeddingVendor::factory()->for($wedding)->create();

    $this->actingAs($user)->withHeader('X-WV-Index-Query', $header)
        ->patch(route('weddings.vendors.update', [$wedding, $vendor]), ['expected_cycle' => '1', 'notes' => 'Saved'])
        ->assertSessionHasNoErrors()->assertRedirect(route('weddings.vendors.index', $wedding));

    expect($vendor->fresh()->notes)->toBe('Saved');
})->with(['duplicate' => 'q=A&q=B', 'brackets' => 'q[]=A', 'unknown URL' => 'return=https%3A%2F%2Fevil.test',
    'malformed encoding' => 'q=%zz', 'oversized' => 'q='.str_repeat('a', 8192)]);

test('update preserves a valid page and delete clamps a disappearing last page', function () {
    [$user, $wedding] = vendorContractContext();
    $vendors = WeddingVendor::factory()->count(16)->for($wedding)->create();
    $vendor = $vendors->first();

    $this->actingAs($user)->withHeader('X-WV-Index-Query', 'page=2')
        ->patch(route('weddings.vendors.update', [$wedding, $vendor]), ['expected_cycle' => '1', 'notes' => 'Updated'])
        ->assertRedirect(route('weddings.vendors.index', ['wedding' => $wedding, 'page' => 2]));
    $vendor->refresh();
    $fingerprint = app(BuildWeddingVendorDeletionFingerprints::class)->handle($wedding, new Collection([$vendor]))[(string) $vendor->id];
    $this->delete(route('weddings.vendors.destroy', [$wedding, $vendor]), [
        'expected_cycle' => '1',
        'confirmed' => true,
        'deletion_fingerprint' => $fingerprint,
    ])
        ->assertRedirect(route('weddings.vendors.index', $wedding));

    $this->assertModelMissing($vendor);
    $this->assertDatabaseCount('wedding_vendors', 15);
});

test('supported signed identifiers round trip exactly and unsigned overflow cannot alias a different record', function () {
    $user = User::factory()->create();
    $tables = ['weddings', 'wedding_members', 'budget_categories', 'wedding_vendors'];
    $created = [];
    try {
        // Connection-local copies avoid advancing the real tables beyond the PHP integer range.
        foreach ($tables as $table) {
            $copy = 'vendor_identifier_'.$table;
            DB::statement('CREATE TEMPORARY TABLE `'.$copy.'` LIKE `'.$table.'`');
            $created[] = $copy;
            DB::statement('CREATE TEMPORARY TABLE `'.$table.'` LIKE `'.$copy.'`');
            $created[] = $table;
            DB::statement('DROP TEMPORARY TABLE `'.$copy.'`');
        }
        $maximum = '9223372036854775807';
        $overflow = '9223372036854775808';
        $wedding = Wedding::factory()->create(['id' => $maximum]);
        DB::table('weddings')->insert([...$wedding->getAttributes(), 'id' => $overflow]);
        WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
        $category = BudgetCategory::factory()->create(['id' => $maximum, 'name' => 'Venue']);
        $vendor = WeddingVendor::factory()->for($wedding)->for($category)->create(['vendor_name' => 'Ordinary boundary vendor']);

        $this->actingAs($user)->get(route('weddings.vendors.index', ['wedding' => $maximum, 'budget_category_id' => $maximum]))
            ->assertInertia(fn (Assert $page) => $page->component('wedding-vendors/index')
                ->where('weddingId', $maximum)->where('filters.budget_category_id', $maximum)
                ->where('defaults.budget_category_id', $maximum)->where('availableCategories.0.id', $maximum)
                ->where('vendors.data.0.budget_category.id', $maximum));
        $this->post(route('weddings.vendors.store', $overflow), ['expected_cycle' => '1', 'vendor_name' => 'Must not alias', 'budget_category_id' => $maximum])->assertNotFound();
        $this->assertDatabaseCount('wedding_vendors', 1);
        $this->patch(route('weddings.vendors.update', [$overflow, $vendor]), ['expected_cycle' => '1', 'notes' => 'Must not alias'])->assertNotFound();
        $this->delete(route('weddings.vendors.destroy', [$overflow, $vendor]), ['expected_cycle' => '1', 'confirmed' => true])->assertNotFound();

        $maximumVendor = WeddingVendor::factory()->for($wedding)->for($category)->create(['id' => $maximum, 'vendor_name' => 'Maximum boundary vendor']);
        DB::table('wedding_vendors')->insert([...$maximumVendor->getAttributes(), 'id' => $overflow, 'vendor_name' => 'Overflow boundary vendor']);
        $this->get(route('weddings.vendors.index', ['wedding' => $maximum, 'q' => 'Maximum boundary']))
            ->assertInertia(fn (Assert $page) => $page->component('wedding-vendors/index')->where('vendors.data.0.id', $maximum));
        $this->get(route('weddings.vendors.show', [$maximum, $maximum]))->assertRedirect(route('weddings.vendors.index', $maximum));
        $this->get(route('weddings.vendors.show', [$maximum, $overflow]))->assertNotFound();
        $this->patch(route('weddings.vendors.update', [$maximum, $overflow]), ['expected_cycle' => '1', 'notes' => 'Must not alias'])->assertNotFound();
        $this->delete(route('weddings.vendors.destroy', [$maximum, $overflow]), ['expected_cycle' => '1', 'confirmed' => true])->assertNotFound();
        $this->assertDatabaseHas('wedding_vendors', ['id' => $maximum, 'notes' => null]);
        $this->get(route('weddings.vendors.index', ['wedding' => $maximum, 'q' => 'Overflow boundary']))->assertNotFound();
        $maximumFingerprint = app(BuildWeddingVendorDeletionFingerprints::class)->handle(
            $wedding,
            new Collection([$maximumVendor->fresh()]),
        )[$maximum];
        $this->deleteJson(route('weddings.vendors.bulk-destroy', $maximum), [
            'expected_cycle' => '1',
            'ids' => [$maximum, $overflow],
            'deletion_fingerprints' => [$maximum => $maximumFingerprint, $overflow => str_repeat('b', 64)],
            'confirmed' => true,
        ])
            ->assertUnprocessable()->assertJsonValidationErrors('ids.1');
        $this->deleteJson(route('weddings.vendors.bulk-destroy', $maximum), [
            'expected_cycle' => '1',
            'ids' => [$maximum],
            'deletion_fingerprints' => [$maximum => $maximumFingerprint],
            'confirmed' => true,
        ])
            ->assertRedirect(route('weddings.vendors.index', $maximum));
        $this->assertDatabaseMissing('wedding_vendors', ['id' => $maximum]);
        $this->assertDatabaseHas('wedding_vendors', ['id' => $overflow]);
    } finally {
        foreach (array_reverse($created) as $table) {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS `'.$table.'`');
        }
    }
});
