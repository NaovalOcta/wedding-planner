<?php

use App\Actions\Appointments\BuildAppointmentManagementData;
use App\Actions\Appointments\ListAppointmentCards;
use App\Actions\Appointments\SummarizeAppointments;
use App\Actions\WeddingVendors\ListWeddingVendors;
use App\Models\Appointment;
use App\Models\BudgetCategory;
use App\Models\RecurrenceGroup;
use App\Models\WeddingVendor;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

beforeEach(function () {
    $this->withoutVite();
});

test('group discovery matches the same survivor without reselecting its canonical representative', function () {
    [$user, $wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T00:00:00+07:00'));
    $group = RecurrenceGroup::factory()->for($wedding)->create(['recurrence_count' => 3]);
    $past = Appointment::factory()->for($wedding)->create(['recurrence_group_id' => $group->id, 'recurrence_sequence' => 1, 'title' => 'Catering A', 'appointment_date' => '2020-01-01']);
    Appointment::factory()->for($wedding)->create(['recurrence_group_id' => $group->id, 'recurrence_sequence' => 2, 'title' => 'Catering B', 'is_cancelled' => true]);
    $representative = Appointment::factory()->for($wedding)->create(['recurrence_group_id' => $group->id, 'recurrence_sequence' => 3, 'title' => 'Representative', 'appointment_date' => '2028-01-01']);
    $list = app(ListAppointmentCards::class);

    $result = $list->handle($user, $wedding, ['q' => 'Catering A', 'status' => 'completed']);
    expect($result->total())->toBe(1);
    expect($result->items()[0])->toMatchArray(['group_id' => (string) $group->id, 'surviving_count' => 3, 'classification' => 'active', 'match' => ['representative_matches' => false]]);
    expect($result->items()[0]['representative']['id'])->toBe((string) $representative->id);
    expect($list->handle($user, $wedding, ['q' => 'Catering A', 'status' => 'cancelled'])->total())->toBe(0);
    $past->forceFill(['is_cancelled' => true])->save();
    expect($list->handle($user, $wedding, ['q' => 'Catering A', 'status' => 'cancelled'])->total())->toBe(1);
});

test('management reads expose exact ids nullable timestamps global counts and bounded nearest data', function () {
    [$user, $wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T00:00:00+07:00'));
    Appointment::factory()->for($wedding)->create(['id' => '9007199254740992', 'appointment_date' => '2028-01-01']);
    $focus = Appointment::factory()->for($wedding)->create(['id' => '9007199254740993', 'appointment_date' => '2028-01-02', 'created_at' => null, 'updated_at' => null]);
    Appointment::factory()->for($wedding)->create(['appointment_date' => '2020-01-01']);
    Appointment::factory()->for($wedding)->create(['appointment_date' => '2028-02-01', 'is_cancelled' => true]);

    $this->actingAs($user)->get(route('weddings.appointments.index', ['wedding' => $wedding, 'q' => 'missing']))
        ->assertInertia(fn (Assert $page) => $page->component('appointments/index')
            ->where('weddingId', (string) $wedding->id)->where('appointments.meta.total', 0)
            ->where('statistics', ['total' => 4, 'upcoming' => 2, 'ongoing' => 0, 'completed' => 1, 'cancelled' => 1])
            ->has('nearestAppointments', 2)->missing('vendorSelector'));
    $this->get(route('weddings.appointments.show', [$wedding, $focus]))
        ->assertInertia(fn (Assert $page) => $page->component('appointments/show')
            ->where('appointment.id', '9007199254740993')->where('appointment.created_at', null)
            ->where('recurrenceGroupSummary', null)->has('appointments')->has('navigationContext'));
});

test('specific status normalizes conflicting classification once and preserves valid query context', function () {
    [$user, $wedding] = appointmentContext();
    $this->actingAs($user)->get(route('weddings.appointments.index', ['wedding' => $wedding, 'classification' => 'history', 'status' => 'upcoming', 'q' => 'Hall']))
        ->assertRedirect(route('weddings.appointments.index', ['wedding' => $wedding, 'status' => 'upcoming', 'q' => 'Hall']));
    $this->get(route('weddings.appointments.index', ['wedding' => $wedding, 'status' => 'upcoming']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.classification', null));
});

test('literal wildcard search and grouped pagination preserve full survivor counts', function () {
    [$user, $wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T00:00:00+07:00'));
    for ($index = 0; $index < 16; $index++) {
        $group = RecurrenceGroup::factory()->for($wedding)->create();
        Appointment::factory()->inGroup($group, 1)->create(['title' => 'Hall 100%_!', 'appointment_date' => '2028-01-01']);
        Appointment::factory()->inGroup($group, 2)->create(['title' => 'Hall 100%_!', 'appointment_date' => '2028-02-01']);
    }
    Appointment::factory()->for($wedding)->create(['title' => 'Hall 100ABC', 'appointment_date' => '2028-01-01']);

    $page = app(ListAppointmentCards::class)->handle($user, $wedding, ['q' => '%_!', 'page' => 2]);

    expect($page->total())->toBe(16);
    expect($page->count())->toBe(1);
    expect($page->items()[0]['surviving_count'])->toBe(2);
    expect($page->items()[0]['match'])->toBe(['representative_matches' => true]);
});

test('selected group loads every survivor with occurrence capabilities and selector-only reads stay lazy', function () {
    [$user, $wedding] = appointmentContext();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    Appointment::factory()->inGroup($group, 1)->create();
    Appointment::factory()->inGroup($group, 2)->cancelled()->create();
    $initial = $this->actingAs($user)->get(route('weddings.recurrence-groups.show', [$wedding, $group]));
    $initial->assertInertia(fn (Assert $page) => $page->component('appointments/group-show')->has('group.occurrences', 2)->where('group.permissions', ['delete' => true])
        ->where('group.occurrences.0.permissions.delete_individual', false)->where('group.occurrences.0.permissions.update', true));
    $this->mock(SummarizeAppointments::class)->shouldNotReceive('handle');
    $this->get(route('weddings.recurrence-groups.show', [$wedding, $group]), ['X-Inertia' => 'true', 'X-Inertia-Version' => $initial->viewData('page')['version'], 'X-Inertia-Partial-Component' => 'appointments/group-show', 'X-Inertia-Partial-Data' => 'vendorSelector'])
        ->assertJsonPath('props.vendorSelector.meta.total', 0)->assertJsonMissingPath('props.appointments');
});

test('selected historical group returns every survivor beyond thirty without truncation', function () {
    [$user, $wedding] = appointmentContext();
    $group = RecurrenceGroup::factory()->for($wedding)->create(['recurrence_count' => 35]);
    for ($sequence = 1; $sequence <= 35; $sequence++) {
        Appointment::factory()->inGroup($group, $sequence)->create([
            'title' => 'Historical '.$sequence,
            'appointment_date' => CarbonImmutable::parse('2028-01-01')->addDays($sequence - 1)->format('Y-m-d'),
        ]);
    }

    $this->actingAs($user)->get(route('weddings.recurrence-groups.show', [$wedding, $group]))
        ->assertInertia(fn (Assert $page) => $page->component('appointments/group-show')
            ->has('group.occurrences', 35)
            ->where('group.surviving_count', 35)
            ->where('group.occurrences.0.recurrence_sequence', 1)
            ->where('group.occurrences.34.recurrence_sequence', 35));
});

test('management composition resolves cards and summary once inside the shared read transaction', function () {
    [$user, $wedding] = appointmentContext();
    $levels = [];
    $list = Mockery::mock(ListAppointmentCards::class);
    $list->shouldReceive('handle')->once()->andReturnUsing(function () use (&$levels): LengthAwarePaginator {
        $levels[] = DB::transactionLevel();

        return new LengthAwarePaginator([], 0, 15, 1);
    });
    $summary = Mockery::mock(SummarizeAppointments::class);
    $summary->shouldReceive('handle')->once()->andReturnUsing(function () use (&$levels): array {
        $levels[] = DB::transactionLevel();

        return ['statistics' => ['total' => 0, 'upcoming' => 0, 'ongoing' => 0, 'completed' => 0, 'cancelled' => 0],
            'assessedAt' => '2027-01-15T00:00:00+07:00', 'nearestAppointments' => []];
    });
    $baseline = DB::transactionLevel();
    $action = new BuildAppointmentManagementData($list, $summary, Mockery::mock(ListWeddingVendors::class));

    $props = $action->handle($user, $wedding, Request::create('/weddings/'.$wedding->id.'/appointments'));
    $appointments = $props['appointments'];
    $statistics = $props['statistics'];

    expect($appointments())->toBe($appointments());
    expect($statistics())->toMatchArray(['total' => 0, 'upcoming' => 0, 'ongoing' => 0, 'completed' => 0, 'cancelled' => 0]);
    expect($levels)->toBe([$baseline + 1, $baseline + 1]);
});

test('response retains one consistent card and statistics snapshot after a later write', function () {
    [$user, $wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T00:00:00+07:00'));
    Appointment::factory()->for($wedding)->create(['appointment_date' => '2028-01-01']);

    $props = app(BuildAppointmentManagementData::class)->handle($user, $wedding, Request::create('/weddings/'.$wedding->id.'/appointments'));
    $cards = $props['appointments']();
    $statistics = $props['statistics']();

    Appointment::factory()->for($wedding)->create(['appointment_date' => '2028-02-01']);

    expect($props['appointments']())->toBe($cards);
    expect($props['statistics']())->toBe($statistics);
});

test('group-aware reads keep query count bounded as page size grows and MySQL can explain the ranked queries', function () {
    [$user, $wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00+07:00'));
    Appointment::factory()->for($wedding)->create(['appointment_date' => '2028-01-01']);
    $counts = [];
    foreach ([1, 15, 100] as $size) {
        if ($size > 1) {
            Appointment::factory()->count($size === 15 ? 14 : 85)->for($wedding)->create(['appointment_date' => '2028-01-01']);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $page = app(ListAppointmentCards::class)->handle($user, $wedding, ['q' => 'consultation', 'per_page' => $size === 1 ? 15 : $size]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $counts[$size] = count($queries);
        expect($page->total())->toBe($size);
        expect($page->count())->toBe($size);
        foreach ($queries as $query) {
            if (str_contains(strtolower($query['query']), 'row_number()')) {
                expect(DB::select('EXPLAIN '.$query['query'], $query['bindings']))->not->toBeEmpty();
            }
        }
    }
    expect(max($counts))->toBeLessThanOrEqual(min($counts) + 1);
    fwrite(STDERR, 'APPOINTMENT_QUERY_COUNTS '.json_encode($counts).PHP_EOL);
});

test('creation and scheduled sorts stay distinct with nulls last in both directions', function () {
    [$user, $wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00+07:00'));
    $bravo = Appointment::factory()->for($wedding)->create(['title' => 'Bravo', 'appointment_date' => '2028-03-01', 'created_at' => '2027-01-03 00:00:00', 'duration' => 60]);
    $alpha = Appointment::factory()->for($wedding)->create(['title' => 'Alpha', 'appointment_date' => '2028-01-01', 'created_at' => null, 'duration' => null]);
    $charlie = Appointment::factory()->for($wedding)->create(['title' => 'Charlie', 'appointment_date' => '2028-02-01', 'created_at' => '2027-01-02 00:00:00', 'duration' => 30]);
    $ids = fn (array $models): array => array_map(fn (Appointment $model): string => (string) $model->id, $models);
    foreach ([['default', 'asc', [$alpha, $charlie, $bravo]], ['title', 'asc', [$alpha, $bravo, $charlie]], ['title', 'desc', [$charlie, $bravo, $alpha]],
        ['created_at', 'asc', [$charlie, $bravo, $alpha]], ['created_at', 'desc', [$bravo, $charlie, $alpha]], ['appointment_date', 'asc', [$alpha, $charlie, $bravo]],
        ['appointment_date', 'desc', [$bravo, $charlie, $alpha]], ['duration', 'asc', [$charlie, $bravo, $alpha]], ['duration', 'desc', [$bravo, $charlie, $alpha]]] as [$sort, $direction, $expected]) {
        $page = app(ListAppointmentCards::class)->handle($user, $wedding, compact('sort', 'direction'));
        expect(array_column(array_column($page->items(), 'representative'), 'id'))->toBe($ids($expected));
    }
});

test('all canonical destinations expose same-component selectors with exact Vendor and category ids', function () {
    [$user, $wedding] = appointmentContext();
    $category = BudgetCategory::factory()->create(['id' => '9007199254740992', 'wedding_id' => $wedding->id]);
    WeddingVendor::factory()->for($wedding)->for($category, 'budgetCategory')->create(['id' => '9007199254740993', 'vendor_name' => 'Exact Vendor']);
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $child = Appointment::factory()->inGroup($group, 1)->create();
    foreach ([['weddings.appointments.index', [$wedding], 'appointments/index'], ['weddings.appointments.show', [$wedding, $child], 'appointments/show'], ['weddings.recurrence-groups.show', [$wedding, $group], 'appointments/group-show']] as [$route, $parameters, $component]) {
        $url = route($route, $parameters);
        $initial = $this->actingAs($user)->get($url);
        $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => $initial->viewData('page')['version'], 'X-Inertia-Partial-Component' => $component, 'X-Inertia-Partial-Data' => 'vendorSelector'])
            ->assertJsonPath('props.vendorSelector.data.0.id', '9007199254740993')
            ->assertJsonPath('props.vendorSelector.data.0.budget_category.id', '9007199254740992')
            ->assertJsonMissingPath('props.appointments');
    }
});
