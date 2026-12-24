<?php

use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;

function budgetPresentationContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create(['id' => '9007199254740993']);

    return [$user, $wedding, $budget];
}

test('index and direct show use the original page and exact authorized context', function () {
    [$user, $wedding, $budget] = budgetPresentationContext();
    foreach (['index', 'show'] as $action) {
        $this->actingAs($user)->get(route('weddings.budgets.'.$action, [$wedding, $budget]))
            ->assertInertia(fn (Assert $page) => $page->component('project/budget/budget-manage')
                ->where('weddingId', (string) $wedding->id)->where('budgets.0.id', '9007199254740993')
                ->where('navigationContext.weddingId', (string) $wedding->id)
                ->has('summary')->has('availableCategories')->where('permissions.create_budget', true));
    }
});

test('JSON expansion is private parent scoped and exact', function () {
    [$user, $wedding, $budget] = budgetPresentationContext();
    Expense::factory()->for($budget)->create(['id' => '9007199254740995', 'amount' => '100', 'paid_amount' => '25', 'expense_date' => '2020-02-29']);
    Expense::factory()->for(Budget::factory()->for($wedding))->create();
    $response = $this->actingAs($user)->getJson(route('weddings.budgets.show', [$wedding, $budget]));
    $response->assertOk()->assertJsonPath('weddingId', (string) $wedding->id)
        ->assertJsonPath('budget.id', '9007199254740993')->assertJsonCount(1, 'expenses')
        ->assertJsonPath('expenses.0.id', '9007199254740995')->assertJsonPath('expenses.0.paid_amount', '25')
        ->assertJsonPath('expenses.0.expense_date', '2020-02-29')->assertJsonMissingPath('budgets')->assertJsonMissingPath('summary');
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect(implode(', ', $response->getVary()))->toContain('Accept', 'X-Inertia');
});

test('Inertia takes precedence over JSON and foreign binding remains denied', function () {
    [$user, $wedding, $budget] = budgetPresentationContext();
    $this->actingAs($user)->get(route('weddings.budgets.show', [$wedding, $budget]))->assertOk();
    $this->get(route('weddings.budgets.show', [$wedding, $budget]), ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion(), 'Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('component', 'project/budget/budget-manage')->assertJsonPath('props.activeBudgetId', (string) $budget->id);
    $this->getJson(route('weddings.budgets.show', [Wedding::factory()->create(), $budget]))->assertNotFound();
});

test('complete child responses retain bounded queries as expense payload grows', function () {
    [$user, $wedding, $budget] = budgetPresentationContext();
    $this->actingAs($user);
    $measure = function (string $kind) use ($wedding, $budget): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $started = hrtime(true);
        $url = route('weddings.budgets.'.($kind === 'index' ? 'index' : 'show'), [$wedding, $budget]);
        $response = $kind === 'json' ? $this->getJson($url) : $this->get($url, ['Accept' => 'text/html']);
        $response->assertOk();
        $result = ['queries' => count(DB::getQueryLog()), 'bytes' => strlen($response->getContent()), 'duration_ms' => (hrtime(true) - $started) / 1000000];
        DB::disableQueryLog();

        return $result;
    };
    $observations = [];
    foreach (['index', 'show', 'json'] as $kind) {
        $observations['empty'][$kind] = $measure($kind);
    }
    Expense::factory()->count(100)->for($budget)->create(['amount' => '100', 'paid_amount' => '0']);
    foreach (['index', 'show', 'json'] as $kind) {
        $observations['hundred'][$kind] = $measure($kind);
        expect($observations['hundred'][$kind]['queries'])->toBeLessThanOrEqual($observations['empty'][$kind]['queries']);
    }
    $this->getJson(route('weddings.budgets.show', [$wedding, $budget]))->assertJsonCount(100, 'expenses');
    if ($output = getenv('BUDGET_PERFORMANCE_OUTPUT')) {
        file_put_contents($output, json_encode($observations, JSON_PRETTY_PRINT));
    }
});
