<?php

use App\Actions\BudgetCategories\DeleteBudgetCategory;
use App\Actions\BudgetCategories\UpdateBudgetCategory;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{User, Wedding} */
function categoryOwnerContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

test('Vendor category mutations return to the same Wedding canonical index', function (string $method) {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $this->actingAs($user)->withHeaders(['X-Category-Origin' => 'vendor', 'X-WV-Index-Query' => 'q=Music&sort=vendor_name&direction=asc&page=999&per_page=30']);
    $url = route('weddings.budget-categories.update', [$wedding, $category]);
    $response = $method === 'PATCH' ? $this->patch($url, ['expected_cycle' => '1', 'name' => 'Updated music']) : $this->delete($url, ['expected_cycle' => '1']);
    $response->assertRedirect(route('weddings.vendors.index', ['wedding' => $wedding, 'q' => 'Music', 'sort' => 'vendor_name', 'direction' => 'asc', 'per_page' => 30]));
    if ($method === 'PATCH') {
        expect($category->fresh()->name)->toBe('Updated music');
    } else {
        $this->assertModelMissing($category);
    }
})->with(['PATCH', 'DELETE']);

test('Vendor category failures return safely with the category error bag and preserve data', function (string $failure) {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Original music']);
    $this->actingAs($user)->from('https://untrusted.example/')->withHeaders(['X-Category-Origin' => 'vendor', 'X-WV-Index-Query' => 'per_page=50', 'X-Inertia-Error-Bag' => 'budgetCategory']);
    if ($failure === 'usage') {
        Budget::factory()->for($wedding)->for($category)->create();
        $response = $this->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1']);
    } else {
        if ($failure === 'duplicate') {
            BudgetCategory::factory()->custom($wedding)->create(['name' => 'Duplicate music']);
        }
        $response = $this->patch(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => $failure === 'duplicate' ? 'Duplicate music' : '']);
    }
    $response->assertRedirect(route('weddings.vendors.index', ['wedding' => $wedding, 'per_page' => 50]))
        ->assertSessionHasErrorsIn('budgetCategory', $failure === 'usage' ? 'budget_category' : 'name');
    expect($category->fresh()->name)->toBe('Original music');
})->with(['invalid', 'duplicate', 'usage']);

test('Vendor category origin cannot bypass scope or current authority', function (string $state, string $method) {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Protected music']);
    if ($state === 'foreign') {
        $category = BudgetCategory::factory()->custom(Wedding::factory()->create())->create(['name' => 'Protected music']);
    } elseif ($state === 'revoked') {
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
    } elseif ($state === 'member') {
        WeddingMember::query()->where('wedding_id', $wedding->id)->update(['role' => 'member']);
    } elseif ($state === 'cancelled') {
        $wedding->update(['status' => 'Cancelled']);
    } else {
        $category = BudgetCategory::factory()->create(['name' => 'Protected global']);
    }
    $original = $category->name;
    $this->actingAs($user)->withHeaders(['X-Category-Origin' => 'vendor']);
    $url = route('weddings.budget-categories.update', [$wedding, $category]);
    $response = $method === 'PATCH' ? $this->patch($url, ['expected_cycle' => '1', 'name' => 'Forbidden change']) : $this->delete($url, ['expected_cycle' => '1']);
    $response->assertStatus(in_array($state, ['foreign', 'global'], true) ? 404 : 403);
    expect($category->fresh()->name)->toBe($original);
})->with(['foreign', 'revoked', 'member', 'cancelled', 'global'])->with(['PATCH', 'DELETE']);

test('category return accepts only a bounded Vendor marker and canonical query', function (string $origin, string $query) {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $this->actingAs($user)->withHeaders(['X-Category-Origin' => $origin, 'X-WV-Index-Query' => $query])
        ->patch(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => 'Canonical music'])
        ->assertRedirect(route($origin === 'vendor' ? 'weddings.vendors.index' : 'weddings.budgets.index', $wedding));
})->with([
    'missing marker' => ['', 'per_page=30'],
    'unknown marker' => ['https://external.example/', 'per_page=30'],
    'malformed escape' => ['vendor', 'q=%ZZ'],
    'duplicate key' => ['vendor', 'page=1&page=2'],
    'oversized query' => ['vendor', 'q='.str_repeat('x', 8193)],
    'foreign query key' => ['vendor', 'wedding=999'],
    'invalid page' => ['vendor', 'page=-1'],
]);

test('deleting the active Vendor category filter removes it from the return query', function () {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $this->actingAs($user)->withHeaders(['X-Category-Origin' => 'vendor', 'X-WV-Index-Query' => 'budget_category_id='.$category->id.'&page=999&per_page=50'])
        ->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])
        ->assertRedirect(route('weddings.vendors.index', ['wedding' => $wedding, 'per_page' => 50]));
    $this->assertModelMissing($category);
});

test('category changes return to the originating Budget detail in the same Wedding', function (string $method) {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $detail = route('weddings.budgets.show', [$wedding, $budget]);

    $this->actingAs($user)->from($detail);
    if ($method === 'PATCH') {
        $this->patch(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => 'Updated category'])
            ->assertRedirect($detail);
        expect($category->fresh()->name)->toBe('Updated category');
    } else {
        $this->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])
            ->assertRedirect($detail);
        $this->assertModelMissing($category);
    }
})->with(['PATCH', 'DELETE']);

test('category changes fall back to Budget index for untrusted or stale origins', function (string $origin) {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $foreign = Budget::factory()->create();
    $budget = Budget::factory()->for($wedding)->create();
    $index = route('weddings.budgets.index', $wedding);
    $referer = match ($origin) {
        'foreign Wedding' => route('weddings.budgets.show', [$foreign->wedding_id, $foreign]),
        'foreign Budget' => $index.'/'.$foreign->id,
        'external host' => 'https://external.example'.route('weddings.budgets.show', [$wedding, $budget], false),
        'stale Budget' => route('weddings.budgets.show', [$wedding, $budget]),
        default => $index,
    };
    if ($origin === 'stale Budget') {
        $budget->delete();
    }

    $this->actingAs($user)->from($referer)->patch(
        route('weddings.budget-categories.update', [$wedding, $category]),
        ['expected_cycle' => '1', 'name' => 'Updated category'],
    )->assertRedirect($index);
    expect($category->fresh()->name)->toBe('Updated category');
})->with(['foreign Wedding', 'foreign Budget', 'external host', 'stale Budget', 'Budget index']);

test('inline category creation trims Unicode whitespace and permits persistent reuse and same ID rename', function () {
    [$user, $wedding] = categoryOwnerContext();
    $this->actingAs($user)->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Transport', 'estimated_amount' => 100, 'custom_category_name' => "\u{00a0}Transportasi\u{3000}",
    ])->assertSessionHasNoErrors();
    $category = $wedding->budgetCategories()->sole();
    expect($category->name)->toBe('Transportasi');
    $this->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Transport again', 'estimated_amount' => 200, 'budget_category_id' => $category->id,
    ])->assertSessionHasNoErrors();
    expect($category->budgets()->count())->toBe(2);
    $this->patch(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => 'Perjalanan'])
        ->assertRedirect(route('weddings.budgets.index', $wedding));
    expect($category->fresh()->name)->toBe('Perjalanan');
    expect($category->budgets()->with('budgetCategory')->get()->pluck('budgetCategory.name')->all())
        ->toBe(['Perjalanan', 'Perjalanan']);
});

test('inline category creation during Budget editing assigns a new persistent category', function () {
    [$user, $wedding] = categoryOwnerContext();
    $budget = Budget::factory()->for($wedding)->create();
    $old = $budget->budgetCategory;
    $this->actingAs($user)->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1',
        'custom_category_name' => 'Transportasi',
    ])->assertSessionHasNoErrors();
    expect($budget->fresh()->budgetCategory->name)->toBe('Transportasi');
    $this->assertModelExists($old);
});

test('category names reject empty Unicode whitespace symbol only and oversized input', function (mixed $name) {
    [$user, $wedding] = categoryOwnerContext();
    $this->actingAs($user)->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Transport', 'estimated_amount' => 100, 'custom_category_name' => $name,
    ])->assertSessionHasErrors('custom_category_name');
    expect($wedding->budgetCategories()->count())->toBe(0);
})->with(['empty' => [''], 'Unicode spaces' => ["\u{00a0}\u{3000}"], 'symbols' => ['?!@#'],
    'emoji' => ['🎉'], 'too long' => [str_repeat('A', 256)], 'array' => [[]]]);

test('exact union collisions reject while case variants and names in another Wedding are allowed', function () {
    [$user, $wedding] = categoryOwnerContext();
    BudgetCategory::factory()->create(['name' => 'Venue']);
    $this->actingAs($user)->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Venue', 'estimated_amount' => 100, 'custom_category_name' => 'Venue',
    ])->assertSessionHasErrors(['custom_category_name' => 'This category name is already available for this Wedding.']);
    $this->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Venue', 'estimated_amount' => 100, 'custom_category_name' => 'venue',
    ])->assertSessionHasNoErrors();
    $category = $wedding->budgetCategories()->sole();
    $this->patch(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => 'Venue'])->assertSessionHasErrors('name');
    $this->patch(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => 'venue'])->assertSessionHasNoErrors();
    $this->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Duplicate', 'estimated_amount' => 100, 'custom_category_name' => 'venue',
    ])->assertSessionHasErrors('custom_category_name');
    BudgetCategory::factory()->custom(Wedding::factory()->create())->create(['name' => 'Transportasi']);
    $this->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Transport', 'estimated_amount' => 100, 'custom_category_name' => 'Transportasi',
    ])->assertSessionHasNoErrors();
});

test('used custom category deletion preserves its Budgets and expenses', function () {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create();
    $expense = Expense::factory()->for($budget)->create();
    $other = Budget::factory()->for($wedding)->create();
    $foreign = Budget::factory()->create();
    $this->actingAs($user)->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])
        ->assertSessionHasErrors('budget_category');
    $this->assertModelExists($category);
    $this->assertModelExists($budget);
    $this->assertModelExists($expense);
    $this->assertModelExists($other);
    $this->assertModelExists($foreign);
});

test('corrupt foreign Wedding category references fail before destructive writes', function () {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $owned = Budget::factory()->for($wedding)->for($category)->create();
    $foreign = Budget::factory()->for($category)->create();
    $expense = Expense::factory()->for($owned)->create();
    $this->actingAs($user)->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])
        ->assertSessionHasErrors('budget_category');
    foreach ([$category, $owned, $foreign, $expense] as $model) {
        $this->assertModelExists($model);
    }
});

test('unused category deletion failure preserves category and unrelated finances', function () {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->create();
    $event = 'eloquent.deleting: '.BudgetCategory::class;
    Event::listen($event, function (): never {
        throw new RuntimeException('Injected category deletion failure');
    });
    try {
        $this->actingAs($user)->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])->assertServerError();
    } finally {
        Event::forget($event);
    }
    foreach ([$category, $budget, $expense] as $model) {
        $this->assertModelExists($model);
    }
});

test('unused custom category can be deleted without changing other records', function () {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $other = Budget::factory()->for($wedding)->create();

    $this->actingAs($user)->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])
        ->assertRedirect(route('weddings.budgets.index', $wedding));

    $this->assertModelMissing($category);
    $this->assertModelExists($other);
});

test('used category deletion is refused by the authoritative Action', function () {
    [$user, $wedding] = categoryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create();
    $expense = Expense::factory()->for($budget)->create();

    expect(fn () => app(DeleteBudgetCategory::class)->handle($user, $category))
        ->toThrow(ValidationException::class);

    foreach ([$category, $budget, $expense] as $model) {
        $this->assertModelExists($model);
    }
});

test('category deletion capability reflects current Budget usage', function () {
    [$user, $wedding] = categoryOwnerContext();
    $used = BudgetCategory::factory()->custom($wedding)->create(['name' => 'A Used']);
    $unused = BudgetCategory::factory()->custom($wedding)->create(['name' => 'B Unused']);
    Budget::factory()->for($wedding)->for($used)->create();

    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('project/budget/budget-manage')
            ->where('availableCategories.0.id', (string) $used->id)
            ->where('availableCategories.0.permissions.delete', false)
            ->where('availableCategories.1.id', (string) $unused->id)
            ->where('availableCategories.1.permissions.delete', true));
});

test('global categories cannot be renamed or deleted by direct Actions', function () {
    [$user] = categoryOwnerContext();
    $global = BudgetCategory::factory()->create();
    expect(fn () => app(UpdateBudgetCategory::class)->handle($user, $global, ['name' => 'Forged']))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(DeleteBudgetCategory::class)->handle($user, $global))
        ->toThrow(AuthorizationException::class);
    $this->assertModelExists($global);
});

test('global category counts never include foreign Wedding usage or private categories', function () {
    [$user, $wedding] = categoryOwnerContext();
    $global = BudgetCategory::factory()->create();
    $ownBudget = Budget::factory()->for($wedding)->for($global)->create();
    Expense::factory()->for($ownBudget)->create();
    $foreign = Budget::factory()->for($global)->create();
    Expense::factory()->count(3)->for($foreign)->create();
    BudgetCategory::factory()->custom($foreign->wedding)->create(['name' => 'Private']);
    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->has('availableCategories', 1)
        ->where('availableCategories.0.budgets_count', 1)->where('availableCategories.0.expenses_count', 1)
        ->where('availableCategories.0.permissions.delete', false));
});
