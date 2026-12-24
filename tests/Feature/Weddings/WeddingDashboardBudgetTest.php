<?php

use App\Actions\Budgets\CreateBudget;
use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\Budgets\UpdateBudget;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->withoutVite();
});

test('dashboard keeps own financial totals while excluding foreign category identity', function () {
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $other = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->owner()->for($otherOwner)->for($other)->create();
    $own = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Own category']);
    $foreign = BudgetCategory::factory()->custom($other)->create(['name' => 'Foreign secret category']);
    $budget = Budget::factory()->for($wedding)->for($own)->create(['estimated_amount' => 1200]);
    Expense::factory()->for($budget)->create(['amount' => 900, 'paid_amount' => 400]);
    Budget::factory()->for($wedding)->for($foreign)->create(['estimated_amount' => 40]);
    Budget::factory()->for($other)->for($foreign)->create(['estimated_amount' => 9999]);

    $writes = [];
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });
    $summary = app(GetWeddingBudgetSummary::class)->forDashboard($owner, $wedding);
    expect($summary['count'])->toBe(2)
        ->and($summary['financials']['total_estimated_budget'])->toBe('1240')
        ->and($summary['financials']['total_expense'])->toBe('900')
        ->and($summary['financials']['remaining_budget'])->toBe('340')
        ->and($summary['categories'])->toBe([['key' => (string) $own->id, 'name' => 'Own category', 'estimate' => '1200']])
        ->and(app(GetWeddingBudgetSummary::class)->handle($otherOwner, $other)['total_estimated_budget'])->toBe('9999')
        ->and($writes)->toBeEmpty();
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk()->assertDontSee('Foreign secret category');
    $this->actingAs($owner)->get(route('weddings.show', $other))->assertForbidden()->assertDontSee('Foreign secret category');
});

test('budget create and update reject foreign and missing category assignments even through actions', function () {
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $other = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->owner()->for($otherOwner)->for($other)->create();
    $global = BudgetCategory::factory()->create();
    $own = BudgetCategory::factory()->custom($wedding)->create();
    $foreign = BudgetCategory::factory()->custom($other)->create();
    $input = ['name' => 'Fixture', 'estimated_amount' => 100, 'budget_category_id' => $global->id];
    $budget = app(CreateBudget::class)->handle($owner, $wedding, $input);
    $secondBudget = app(CreateBudget::class)->handle($owner, $wedding, [...$input, 'budget_category_id' => $own->id]);
    app(UpdateBudget::class)->handle($owner, $budget, ['budget_category_id' => $own->id]);
    app(UpdateBudget::class)->handle($owner, $secondBudget, ['budget_category_id' => $global->id]);
    $this->actingAs($owner)->post(route('weddings.budgets.store', $wedding), [...$input, 'expected_cycle' => '1'])->assertSessionHasNoErrors();
    $httpBudget = $wedding->budgets()->orderByDesc('id')->firstOrFail();
    $this->patch(route('weddings.budgets.update', [$wedding, $httpBudget]), ['budget_category_id' => $own->id, 'expected_cycle' => '1'])->assertSessionHasNoErrors();
    expect($httpBudget->fresh()->budget_category_id)->toBe($own->id);
    app(UpdateBudget::class)->handle($owner, $budget, ['name' => 'Partial update']);
    expect($budget->fresh()->budget_category_id)->toBe($own->id);
    $before = $budget->fresh()->getAttributes();
    $foreignBudget = Budget::factory()->for($other)->for($foreign)->create(['estimated_amount' => 300]);
    $foreignBefore = $foreignBudget->fresh()->getAttributes();
    $ownExpense = Expense::factory()->for($budget)->create(['amount' => 30, 'paid_amount' => 10]);
    $foreignExpense = Expense::factory()->for($foreignBudget)->create(['amount' => 80, 'paid_amount' => 40]);
    $ownExpenseBefore = $ownExpense->fresh()->getAttributes();
    $foreignExpenseBefore = $foreignExpense->fresh()->getAttributes();
    foreach ([$foreign->id, 999999999] as $invalid) {
        expect(fn () => app(CreateBudget::class)->handle($owner, $wedding, [...$input, 'budget_category_id' => $invalid]))->toThrow(ValidationException::class);
        expect(fn () => app(UpdateBudget::class)->handle($owner, $budget, ['budget_category_id' => $invalid]))->toThrow(ValidationException::class);
        $this->actingAs($owner)->post(route('weddings.budgets.store', $wedding), [...$input, 'budget_category_id' => $invalid, 'expected_cycle' => '1'])->assertSessionHasErrors('budget_category_id');
        $this->patch(route('weddings.budgets.update', [$wedding, $budget]), ['budget_category_id' => $invalid, 'expected_cycle' => '1'])->assertSessionHasErrors('budget_category_id');
    }
    expect(fn () => app(UpdateBudget::class)->handle($otherOwner, $budget, ['name' => 'Forged']))->toThrow(AuthorizationException::class);
    expect(fn () => app(CreateBudget::class)->handle($owner, $wedding, [...$input, 'wedding_id' => $other->id]))->toThrow(ValidationException::class);
    expect(fn () => app(UpdateBudget::class)->handle($owner, $budget, ['wedding_id' => $other->id]))->toThrow(ValidationException::class);
    $this->actingAs($owner)->patch(route('weddings.budgets.update', [$wedding, $foreignBudget]), ['expected_cycle' => '1', 'name' => 'Forged'])->assertNotFound();
    $this->actingAs($otherOwner)->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1', 'name' => 'Forged'])->assertForbidden();
    $this->actingAs($owner)->post(route('weddings.budgets.store', $wedding), [...$input, 'wedding_id' => $other->id, 'expected_cycle' => '1'])->assertSessionHasErrors('wedding_id');
    expect($budget->fresh()->getAttributes())->toBe($before)->and($foreignBudget->fresh()->getAttributes())->toBe($foreignBefore)
        ->and($ownExpense->fresh()->getAttributes())->toBe($ownExpenseBefore)->and($foreignExpense->fresh()->getAttributes())->toBe($foreignExpenseBefore)
        ->and($wedding->budgets()->count())->toBe(3)->and($other->budgets()->count())->toBe(1);
});

test('dashboard budget ranks at most four categories and keeps unknown payments distinct from zero', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $categories = [];
    $unknownExpense = null;
    foreach ([300, 300, 250, 200, 150] as $index => $estimate) {
        $category = $index === 0
            ? BudgetCategory::factory()->create(['name' => 'Shared name'])
            : BudgetCategory::factory()->custom($wedding)->create(['name' => $index === 1 ? 'Shared name' : 'Category '.$index]);
        $categories[] = $category;
        $budget = Budget::factory()->for($wedding)->for($category)->create(['estimated_amount' => $estimate]);
        if ($index === 0) {
            Expense::factory()->for($budget)->create(['amount' => 600, 'paid_amount' => 400]);
            $unknownExpense = Expense::factory()->for($budget)->create(['amount' => 300, 'paid_amount' => null]);
        }
    }

    $summary = app(GetWeddingBudgetSummary::class)->forDashboard($owner, $wedding);
    expect(array_column($summary['categories'], 'key'))->toBe(array_map(fn ($category) => (string) $category->id, array_slice($categories, 0, 4)))
        ->and($summary['financials']['total_estimated_budget'])->toBe('1200')
        ->and($summary['financials']['total_expense'])->toBe('900')
        ->and($summary['financials']['remaining_budget'])->toBe('300')
        ->and($summary['financials']['known_paid_amount'])->toBe('400')
        ->and($summary['financials']['total_paid_amount'])->toBeNull()
        ->and($summary['financials']['unknown_payment_expenses_count'])->toBe(1)
        ->and($summary['financials']['payment_progress_percentage'])->toBeNull();
    expect($summary['financials'])->toBe(app(GetWeddingBudgetSummary::class)->handle($owner, $wedding));
    $unknownExpense->update(['paid_amount' => 200]);
    $complete = app(GetWeddingBudgetSummary::class)->forDashboard($owner, $wedding)['financials'];
    expect($complete['known_paid_amount'])->toBe('600')->and($complete['total_paid_amount'])->toBe('600')
        ->and($complete['remaining_payment'])->toBe('300')->and($complete['payment_progress_percentage'])->toBe('66.67')
        ->and($complete['payment_data_complete'])->toBeTrue()
        ->and($complete)->toBe(app(GetWeddingBudgetSummary::class)->handle($owner, $wedding));
});

test('dashboard budget preserves zero negative and large exact amounts', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $summary = app(GetWeddingBudgetSummary::class);
    expect($summary->forDashboard($owner, $wedding)['count'])->toBe(0);
    $budget = Budget::factory()->for($wedding)->for($category)->create(['estimated_amount' => 0]);
    expect($summary->forDashboard($owner, $wedding)['financials']['payment_progress_percentage'])->toBeNull();
    $budget->update(['estimated_amount' => 100]);
    Expense::factory()->for($budget)->create(['amount' => 150, 'paid_amount' => 50]);
    $result = $summary->forDashboard($owner, $wedding)['financials'];
    expect($result['remaining_budget'])->toBe('-50')->and($result['is_over_budget'])->toBeTrue()
        ->and($result['remaining_payment'])->toBe('100')->and($result['payment_progress_percentage'])->toBe('33.33');
    Budget::factory()->count(10)->for($wedding)->for($category)->create(['estimated_amount' => '999999999999999']);
    expect($summary->forDashboard($owner, $wedding)['financials']['total_estimated_budget'])->toBe('10000000000000090');
});

test('global category aggregates remain scoped to each wedding', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $weddingA = Wedding::factory()->create();
    $weddingB = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($ownerA)->for($weddingA)->create();
    WeddingMember::factory()->owner()->for($ownerB)->for($weddingB)->create();
    $global = BudgetCategory::factory()->create();
    Budget::factory()->for($weddingA)->for($global)->create(['estimated_amount' => 10]);
    Budget::factory()->for($weddingB)->for($global)->create(['estimated_amount' => 20]);
    $action = app(GetWeddingBudgetSummary::class);
    $a = $action->forDashboard($ownerA, $weddingA);
    $b = $action->forDashboard($ownerB, $weddingB);
    expect($a['count'])->toBe(1)->and($a['financials']['total_estimated_budget'])->toBe('10')->and($a['categories'][0]['estimate'])->toBe('10')
        ->and($b['count'])->toBe(1)->and($b['financials']['total_estimated_budget'])->toBe('20')->and($b['categories'][0]['estimate'])->toBe('20');
});
