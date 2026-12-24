<?php

use App\Actions\Weddings\BuildWeddingDashboardData;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Event;
use App\Models\Expense;
use App\Models\Guest;
use App\Models\RecurrenceGroup;
use App\Models\Rsvp;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;

beforeEach(function (): void {
    $this->withoutVite();
});

test('dashboard query count does not grow with task rows and the payload remains bounded', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_name' => str_repeat('W', 255), 'description' => str_repeat('D', 512)]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Task::factory()->count(8)->for($wedding)->create();
    $categories = BudgetCategory::factory()->count(5)->custom($wedding)->create();
    foreach ($categories as $index => $category) {
        $category->forceFill(['name' => str_repeat('C', 250).$index])->save();
    }
    $budgets = collect();
    foreach (range(0, 7) as $index) {
        $budgets->push(Budget::factory()->for($wedding)->for($categories[$index % 5])->create());
    }
    foreach ($budgets as $budget) {
        Expense::factory()->count(2)->for($budget)->create();
    }
    Event::factory()->scheduled()->count(8)->for($wedding)->create(['title' => str_repeat('E', 255), 'location' => str_repeat('L', 255)]);
    $groups = RecurrenceGroup::factory()->count(2)->for($wedding)->create(['recurrence_count' => 10]);
    foreach ($groups as $group) {
        foreach ([1, 2] as $sequence) {
            Appointment::factory()->inGroup($group, $sequence)->create(['title' => str_repeat('A', 255), 'location' => str_repeat('L', 255)]);
        }
    }
    Appointment::factory()->count(4)->for($wedding)->create(['title' => str_repeat('A', 255), 'location' => str_repeat('L', 255)]);
    $guests = Guest::factory()->count(8)->for($wedding)->create();
    foreach ($guests->take(4) as $guest) {
        Rsvp::factory()->for($guest)->create();
    }
    $queries = [];
    $selectStatements = [];
    $eventsHydrated = 0;
    $appointmentsHydrated = 0;
    Event::retrieved(function () use (&$eventsHydrated): void {
        $eventsHydrated++;
    });
    Appointment::retrieved(function () use (&$appointmentsHydrated): void {
        $appointmentsHydrated++;
    });
    DB::listen(function (QueryExecuted $query) use (&$queries, &$selectStatements): void {
        if (str_starts_with(strtolower(ltrim($query->sql)), 'select')) {
            $queries[] = $query->sql;
            $selectStatements[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
        }
    });
    $this->actingAs($owner);
    $first = $this->get(route('weddings.show', $wedding))->assertOk();
    $small = count($queries);
    $smallEventsHydrated = $eventsHydrated;
    $smallAppointmentsHydrated = $appointmentsHydrated;
    $smallDashboard = $first->viewData('page')['props']['dashboard'];
    $smallPayloadBytes = strlen(json_encode($smallDashboard, JSON_THROW_ON_ERROR));
    $smallMetricStatementCounts = [];
    foreach (['tasks', 'budgets', 'events', 'appointments', 'guests'] as $source) {
        $metricStatements = array_filter($queries, fn (string $sql): bool => str_contains(strtolower($sql), 'from `'.$source.'`'));
        $smallMetricStatementCounts[$source] = count($metricStatements);
    }
    $explainSummary = [];
    foreach (['tasks', 'budgets', 'events', 'appointments', 'guests'] as $source) {
        $metricStatements = array_values(array_filter(
            $selectStatements,
            fn (array $statement): bool => str_contains(strtolower($statement['sql']), 'from `'.$source.'`'),
        ));
        $plan = DB::select('EXPLAIN '.$metricStatements[0]['sql'], $metricStatements[0]['bindings']);
        expect($plan)->not->toBeEmpty();
        $explainSummary[$source] = array_map(static fn (object $row): array => [
            'table' => $row->table ?? null,
            'type' => $row->type ?? null,
            'key' => $row->key ?? null,
            'possible_keys' => $row->possible_keys ?? null,
            'rows' => $row->rows ?? null,
            'extra' => $row->Extra ?? null,
        ], $plan);
    }
    fwrite(STDOUT, 'DASHBOARD_EXPLAIN '.json_encode($explainSummary, JSON_THROW_ON_ERROR).PHP_EOL);
    $appointmentStatement = array_values(array_filter($queries, fn (string $sql): bool => str_contains(strtolower($sql), 'from `appointments`')))[0];
    expect(strtolower($appointmentStatement))->toContain('limit 4');
    $this->mock(BuildWeddingDashboardData::class, function (MockInterface $mock): void {
        $mock->shouldReceive('handle')->andReturn(BuildWeddingDashboardData::unavailable());
    });
    $queries = [];
    $this->get(route('weddings.show', $wedding))->assertOk();
    $withoutMetrics = count($queries);
    $this->app->forgetInstance(BuildWeddingDashboardData::class);
    Task::factory()->count(992)->for($wedding)->create();
    $extraBudgets = collect();
    foreach (range(0, 91) as $index) {
        $extraBudgets->push(Budget::factory()->for($wedding)->for($categories[$index % 5])->create());
    }
    foreach ($extraBudgets as $budget) {
        Expense::factory()->count(4)->for($budget)->create();
    }
    foreach ($budgets as $budget) {
        Expense::factory()->count(2)->for($budget)->create();
    }
    Event::factory()->scheduled()->count(192)->for($wedding)->create(['title' => str_repeat('E', 255), 'location' => str_repeat('L', 255)]);
    foreach ($groups as $group) {
        foreach (range(3, 10) as $sequence) {
            Appointment::factory()->inGroup($group, $sequence)->create(['title' => str_repeat('A', 255), 'location' => str_repeat('L', 255)]);
        }
    }
    $extraGroups = RecurrenceGroup::factory()->count(18)->for($wedding)->create(['recurrence_count' => 10]);
    foreach ($extraGroups as $group) {
        foreach (range(1, 10) as $sequence) {
            Appointment::factory()->inGroup($group, $sequence)->create(['title' => str_repeat('A', 255), 'location' => str_repeat('L', 255)]);
        }
    }
    Appointment::factory()->count(36)->for($wedding)->create(['title' => str_repeat('A', 255), 'location' => str_repeat('L', 255)]);
    $extraGuests = Guest::factory()->count(492)->for($wedding)->create();
    foreach ($extraGuests->take(346) as $guest) {
        Rsvp::factory()->for($guest)->create();
    }
    $queries = [];
    $selectStatements = [];
    $eventsHydrated = 0;
    $appointmentsHydrated = 0;
    $second = $this->get(route('weddings.show', $wedding))->assertOk();
    $large = count($queries);
    $largeEventsHydrated = $eventsHydrated;
    $largeAppointmentsHydrated = $appointmentsHydrated;
    $largeDashboard = $second->viewData('page')['props']['dashboard'];
    $largePayloadBytes = strlen(json_encode($largeDashboard, JSON_THROW_ON_ERROR));
    $largeMetricStatementCounts = [];
    foreach (['tasks', 'budgets', 'events', 'appointments', 'guests'] as $source) {
        $metricStatements = array_filter($queries, fn (string $sql): bool => str_contains(strtolower($sql), 'from `'.$source.'`'));
        $largeMetricStatementCounts[$source] = count($metricStatements);
    }
    $largeExplainSummary = [];
    foreach (['tasks', 'budgets', 'events', 'appointments', 'guests'] as $source) {
        $metricStatements = array_values(array_filter(
            $selectStatements,
            fn (array $statement): bool => str_contains(strtolower($statement['sql']), 'from `'.$source.'`'),
        ));
        $plan = DB::select('EXPLAIN '.$metricStatements[0]['sql'], $metricStatements[0]['bindings']);
        expect($plan)->not->toBeEmpty();
        $largeExplainSummary[$source] = array_map(static fn (object $row): array => [
            'table' => $row->table ?? null,
            'type' => $row->type ?? null,
            'key' => $row->key ?? null,
            'possible_keys' => $row->possible_keys ?? null,
            'rows' => $row->rows ?? null,
            'extra' => $row->Extra ?? null,
        ], $plan);
    }
    fwrite(STDOUT, 'DASHBOARD_EXPLAIN_LARGE '.json_encode($largeExplainSummary, JSON_THROW_ON_ERROR).PHP_EOL);
    $performanceMeasurements = [
        'small' => [
            'selects' => $small,
            'metricSelects' => $smallMetricStatementCounts,
            'eventHydrated' => $smallEventsHydrated,
            'appointmentHydrated' => $smallAppointmentsHydrated,
            'totalActivityCandidatesHydrated' => $smallEventsHydrated + $smallAppointmentsHydrated,
            'payloadBytes' => $smallPayloadBytes,
            'eligibleTasks' => $smallDashboard['planning']['data']['eligibleTasks'],
            'budgetCategories' => count($smallDashboard['budget']['data']['categories']),
            'activities' => count($smallDashboard['activities']['data'] ?? []),
        ],
        'withoutMetricsSelects' => $withoutMetrics,
        'metricSelectDelta' => $small - $withoutMetrics,
        'large' => [
            'selects' => $large,
            'metricSelects' => $largeMetricStatementCounts,
            'eventHydrated' => $largeEventsHydrated,
            'appointmentHydrated' => $largeAppointmentsHydrated,
            'totalActivityCandidatesHydrated' => $largeEventsHydrated + $largeAppointmentsHydrated,
            'payloadBytes' => $largePayloadBytes,
            'eligibleTasks' => $largeDashboard['planning']['data']['eligibleTasks'],
            'budgetCategories' => count($largeDashboard['budget']['data']['categories']),
            'activities' => count($largeDashboard['activities']['data'] ?? []),
        ],
    ];
    fwrite(STDOUT, 'DASHBOARD_METRICS '.json_encode($performanceMeasurements, JSON_THROW_ON_ERROR).PHP_EOL);
    expect($large)->toBe($small)->and($small - $withoutMetrics)->toBeLessThanOrEqual(22)
        ->and($smallEventsHydrated)->toBeLessThanOrEqual(4)
        ->and($largeEventsHydrated)->toBeLessThanOrEqual(4)
        ->and($smallMetricStatementCounts)->toBe(['tasks' => 1, 'budgets' => 1, 'events' => 1, 'appointments' => 1, 'guests' => 1])
        ->and($largeMetricStatementCounts)->toBe(['tasks' => 1, 'budgets' => 1, 'events' => 1, 'appointments' => 1, 'guests' => 1])
        ->and($smallEventsHydrated + $smallAppointmentsHydrated)->toBeLessThanOrEqual(8)
        ->and($largeEventsHydrated + $largeAppointmentsHydrated)->toBeLessThanOrEqual(8)
        ->and($smallPayloadBytes)->toBeLessThanOrEqual(16384)
        ->and($largePayloadBytes)->toBeLessThanOrEqual(16384)
        ->and($first->viewData('page')['props']['dashboard']['planning']['data']['eligibleTasks'])->toBe(8)
        ->and($largeDashboard['planning']['data']['eligibleTasks'])->toBe(1000)
        ->and($smallDashboard['budget']['data']['categories'])->toHaveCount(4)
        ->and($largeDashboard['budget']['data']['categories'])->toHaveCount(4)
        ->and($smallDashboard['activities']['data'])->toHaveCount(4)
        ->and($largeDashboard['activities']['data'])->toHaveCount(4);
});
