<?php

use App\Actions\Weddings\BuildWeddingDashboardData;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Checklist;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

test('dashboard rejects identifiers that cannot survive the model integer cast', function () {
    $wedding = new Wedding;
    $wedding->setRawAttributes(['id' => '9223372036854775808'], true);
    expect(BuildWeddingDashboardData::hasExactKey($wedding))->toBeFalse();
    $wedding->setRawAttributes(['id' => '9007199254740993'], true);
    expect(BuildWeddingDashboardData::hasExactKey($wedding))->toBeTrue();
});

test('dashboard route binding fails closed for a Wedding id above the PHP integer range', function () {
    $actor = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($actor)->for($wedding)->create();
    $oversizedId = '9223372036854775808';
    $this->actingAs($actor)->get(route('weddings.show', $wedding))->assertOk();

    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower(ltrim($query->sql)), 'select')) {
            $queries[] = $query->sql;
        }
    });
    $this->get('/weddings/'.$oversizedId)->assertNotFound();
    expect(array_filter($queries, static fn (string $sql): bool => preg_match('/\b(?:wedding_members|tasks|budgets|events|appointments|guests)\b/i', $sql) === 1))->toBeEmpty();
});

test('dashboard counts grouped and standalone tasks only for the selected wedding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $checklist = Checklist::factory()->for($wedding)->create();
    $grouped = Task::factory()->grouped($checklist)->create(['status' => 'completed']);
    Task::factory()->for($wedding)->create(['status' => 'completed']);
    Task::factory()->for($wedding)->create(['status' => 'todo']);
    Task::factory()->for($wedding)->create(['status' => 'in_progress']);
    Task::factory()->for($wedding)->create(['status' => 'cancelled']);
    Task::factory()->create(['status' => 'completed']);

    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('project/dashboard')
            ->where('dashboard.planning.state', 'ready')
            ->where('dashboard.planning.data.eligibleTasks', 4)
            ->where('dashboard.planning.data.completedTasks', 2)
            ->where('dashboard.planning.data.progressPercent', 50));
    $grouped->forceFill(['checklist_id' => null])->save();
    $this->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.planning.data.eligibleTasks', 4)->where('dashboard.planning.data.completedTasks', 2)
        ->where('dashboard.planning.data.progressPercent', 50));
});

test('dashboard entry respects owner member and unrelated wedding boundaries', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('project/dashboard')
            ->has('dashboard.wedding')->has('dashboard.planning')->has('dashboard.budget')
            ->has('dashboard.activities')->has('dashboard.guests')->has('guestInvitation.state')
            ->has('guestInvitation.generation')->has('guestInvitation.expires_at')->has('guestInvitation.can_generate')
            ->has('guestInvitation.can_copy')->has('guestInvitation.can_regenerate')->has('navigationContext')->has('auth.user'));
    $this->actingAs($member)->get(route('invited-projects.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('project/dashboard')
            ->has('dashboard')->missing('guestInvitation'));
    $this->actingAs($outsider)->get(route('weddings.show', $wedding))->assertForbidden();
    $this->actingAs($member)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->component('dashboard')->missing('dashboard'));
    $this->get(route('invited-projects.index'))->assertInertia(fn (Assert $page) => $page->component('dashboard')->missing('dashboard'));
});

test('denied dashboard requests do not query metric sources', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $metricQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$metricQueries): void {
        if (preg_match('/\bfrom\s+`?(tasks|budgets|expenses|events|appointments|guests|rsvps)`?\b/i', $query->sql)) {
            $metricQueries[] = $query->sql;
        }
    });
    $this->actingAs($outsider)->get(route('weddings.show', $wedding))->assertForbidden();
    expect($metricQueries)->toBeEmpty();
});

test('dashboard action rejects an unrelated actor before reading summaries', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $metricQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$metricQueries): void {
        if (preg_match('/\bfrom\s+`?(tasks|budgets|expenses|events|appointments|guests|rsvps)`?\b/i', $query->sql)) {
            $metricQueries[] = $query->sql;
        }
    });
    expect(fn () => app(BuildWeddingDashboardData::class)->handle($outsider, $wedding, CarbonImmutable::now('Asia/Jakarta')))
        ->toThrow(AuthorizationException::class);
    expect($metricQueries)->toBeEmpty();
});

test('dashboard action rechecks the persisted wedding before member reads', function () {
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->for($member)->for($wedding)->create();
    Wedding::query()->whereKey($wedding->id)->update(['status' => 'Cancelled']);

    expect(fn () => app(BuildWeddingDashboardData::class)->handle($member, $wedding, CarbonImmutable::now('Asia/Jakarta')))
        ->toThrow(AuthorizationException::class);
});

test('dashboard action does not read summaries for an actor made ineligible after the caller loaded it', function (string $change) {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $attributes = $change === 'deactivated'
        ? ['account_status' => 'deactivated', 'deactivated_at' => now()]
        : ['email_verified_at' => null];
    User::query()->whereKey($owner->id)->update($attributes);
    $metricQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$metricQueries): void {
        if (preg_match('/\bfrom\s+`?(tasks|budgets|expenses|events|appointments|guests|rsvps)`?\b/i', $query->sql)) {
            $metricQueries[] = $query->sql;
        }
    });

    $dashboard = app(BuildWeddingDashboardData::class)->handle($owner, $wedding, CarbonImmutable::now('Asia/Jakarta'));
    expect($dashboard)->toBe(BuildWeddingDashboardData::unavailable())->and($metricQueries)->toBeEmpty();
})->with(['deactivated', 'unverified']);

test('member on incomplete wedding receives unavailable cards rather than empty data', function () {
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete']);
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $this->actingAs($member)->get(route('invited-projects.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('dashboard.wedding.state', 'unavailable')
            ->where('dashboard.planning.state', 'unavailable')->where('dashboard.budget.state', 'unavailable')
            ->where('dashboard.activities.state', 'unavailable')->where('dashboard.guests.state', 'unavailable'));
});

test('event capability denial does not prevent permitted appointment summary', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta'));
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'draft']);
    WeddingMember::factory()->for($member)->for($wedding)->create();
    Appointment::factory()->for($wedding)->create(['appointment_date' => '2030-01-01']);
    Event::factory()->scheduled()->for($wedding)->create();
    $eventQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$eventQueries): void {
        if (str_contains(strtolower($query->sql), 'from `events`')) {
            $eventQueries[] = $query->sql;
        }
    });
    $this->actingAs($member)->get(route('weddings.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('dashboard.activities.state', 'ready')
            ->where('dashboard.activities.sources.0', 'appointment')->where('navigationContext.eventsTarget', null));
    expect($eventQueries)->toBeEmpty();
});

test('dashboard planning is empty when only cancelled tasks exist', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Task::factory()->for($wedding)->create(['status' => 'cancelled']);

    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('dashboard.planning.state', 'empty')
            ->missing('dashboard.planning.data'));
});

test('dashboard planning rounds half up and keeps a valid zero ready', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $task = Task::factory()->for($wedding)->create(['status' => 'todo']);
    Task::factory()->count(7)->for($wedding)->create(['status' => 'todo']);
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.planning.state', 'ready')->where('dashboard.planning.data.progressPercent', 0));
    $task->update(['status' => 'completed']);
    $this->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.planning.data.eligibleTasks', 8)->where('dashboard.planning.data.progressPercent', 13));
});

test('dashboard revisit reflects task changes without writing wedding domain data', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $task = Task::factory()->for($wedding)->create(['status' => 'todo']);
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page->where('dashboard.planning.data.progressPercent', 0));
    $task->update(['status' => 'completed']);
    $domainWrites = [];
    DB::listen(function (QueryExecuted $query) use (&$domainWrites): void {
        if (preg_match('/^\s*(insert|update|delete|replace)\b.*\b(weddings|tasks|budgets|expenses|guests|rsvps|appointments|events)\b/i', $query->sql)) {
            $domainWrites[] = $query->sql;
        }
    });
    $this->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page->where('dashboard.planning.data.progressPercent', 100));
    expect($domainWrites)->toBeEmpty();
});

test('dashboard revisit refreshes planning budget activities and guest aggregates together', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Task::factory()->count(2)->for($wedding)->create(['status' => 'completed']);
    $task = Task::factory()->for($wedding)->create(['status' => 'todo']);
    Task::factory()->for($wedding)->create(['status' => 'in_progress']);
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create(['estimated_amount' => 1200]);
    $event = Event::factory()->scheduled()->for($wedding)->create(['start_at' => '2026-12-10 03:00:00', 'end_at' => '2026-12-10 04:00:00']);
    $a = Guest::factory()->verified('+6281234567811')->for($wedding)->create();
    $b = Guest::factory()->verified('+6281234567812')->for($wedding)->create();
    $pending = Guest::factory()->verified('+6281234567813')->awaitingReconfirmation()->for($wedding)->create();
    Guest::factory()->for($wedding)->create();
    Rsvp::factory()->for($a)->create(['pax_confirmed' => 2]);
    Rsvp::factory()->for($b)->create(['pax_confirmed' => 3]);
    Rsvp::factory()->for($pending)->create(['pax_confirmed' => 2]);
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.planning.data.progressPercent', 50)->where('dashboard.budget.data.estimate', '1200')
        ->where('dashboard.guests.data.attendingGroups', 2)->where('dashboard.guests.data.attendingPeople', 5)
        ->where('dashboard.guests.data.pendingGroups', 2));
    $task->update(['status' => 'completed']);
    $budget->update(['estimated_amount' => 1300]);
    $event->update(['start_at' => '2026-12-09 03:05:00', 'end_at' => '2026-12-09 04:05:00']);
    $pending->forceFill(['requires_reconfirmation' => false])->save();
    $this->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.planning.data.progressPercent', 75)->where('dashboard.budget.data.estimate', '1300')
        ->where('dashboard.activities.data.0.key', (string) $event->id)->where('dashboard.activities.data.0.timing', 'upcoming')
        ->where('dashboard.guests.data.attendingGroups', 3)->where('dashboard.guests.data.attendingPeople', 7)
        ->where('dashboard.guests.data.pendingGroups', 1));
});

test('dashboard displays lifecycle and countdown using Jakarta calendar days without changing persisted status', function (string $instant, string $status, string $countdown) {
    $this->travelTo(CarbonImmutable::parse($instant, 'Asia/Jakarta'));
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_date' => '2026-12-10',
        'wedding_end_date' => '2026-12-12',
        'status' => 'Planning',
        'initial_guest_count' => 80,
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.wedding.state', 'ready')
            ->where('dashboard.wedding.data.statusLabel', $status)
            ->where('dashboard.wedding.data.countdownLabel', $countdown)
            ->where('dashboard.wedding.data.estimateLabel', 'Perkiraan awal: 80 orang'));
    expect($wedding->fresh()->status)->toBe('Planning');
})->with([
    ['2026-12-09 23:59:59', 'Planning', 'H-1'],
    ['2026-12-10 00:00:00', 'In Progress', 'Hari H'],
    ['2026-12-12 23:59:59', 'In Progress', 'Sedang berlangsung'],
    ['2026-12-13 00:00:00', 'Completed', 'Selesai'],
]);

test('invalid raw dates and cancelled wedding never produce a countdown', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $action = app(BuildWeddingDashboardData::class);
    $summary = new ReflectionMethod($action, 'weddingSummary');
    $raw = $wedding->getRawOriginal();
    $wedding->setRawAttributes([...$raw, 'wedding_date' => '2026-02-30', 'wedding_end_date' => '2026-03-01'], true);
    $invalid = $summary->invoke($action, $wedding, CarbonImmutable::parse('2026-02-01', 'Asia/Jakarta'));
    expect($invalid['statusLabel'])->toBe('Status belum tersedia')
        ->and($invalid['dateLabel'])->toBeNull()->and($invalid['countdownLabel'])->toBeNull();
    $wedding->setRawAttributes([...$raw, 'wedding_date' => '2026-12-12', 'wedding_end_date' => '2026-12-10', 'initial_guest_count' => 0], true);
    $reversed = $summary->invoke($action, $wedding, CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta'));
    expect($reversed['statusLabel'])->toBe('Status belum tersedia')->and($reversed['dateLabel'])->toBeNull()
        ->and($reversed['countdownLabel'])->toBeNull()->and($reversed['estimateLabel'])->toBe('Perkiraan awal: 0 orang');
    $wedding->setRawAttributes([...$raw, 'wedding_date' => null, 'wedding_end_date' => null, 'initial_guest_count' => null], true);
    $missing = $summary->invoke($action, $wedding, CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta'));
    expect($missing['statusLabel'])->toBe('Status belum tersedia')->and($missing['dateLabel'])->toBeNull()
        ->and($missing['countdownLabel'])->toBeNull()->and($missing['estimateLabel'])->toBeNull();
    $wedding->setRawAttributes([...$raw, 'wedding_date' => '2026-12-10', 'wedding_end_date' => '2026-12-12', 'status' => 'Cancelled'], true);
    $cancelled = $summary->invoke($action, $wedding, CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta'));
    expect($cancelled['statusLabel'])->toBe('Cancelled')->and($cancelled['countdownLabel'])->toBeNull();
});

test('cycle change during projection discards every dashboard card', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Task::factory()->for($wedding)->create(['status' => 'todo']);
    $changed = false;
    DB::listen(function (QueryExecuted $query) use ($wedding, &$changed): void {
        if (! $changed && str_contains(strtolower($query->sql), 'from `tasks`')) {
            $changed = true;
            Wedding::query()->whereKey($wedding->id)->increment('planning_cycle_version');
        }
    });

    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.wedding.state', 'unavailable')->where('dashboard.planning.state', 'unavailable')
            ->where('dashboard.budget.state', 'unavailable')->where('dashboard.activities.state', 'unavailable')
            ->where('dashboard.guests.state', 'unavailable'));
    expect($changed)->toBeTrue();
});

test('partial dashboard request still replaces dashboard and clears owner metadata for member', function () {
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $initial = $this->actingAs($member)->get(route('weddings.show', $wedding))->assertOk();
    $this->get(route('weddings.show', $wedding), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $initial->viewData('page')['version'],
        'X-Inertia-Partial-Component' => 'project/dashboard',
        'X-Inertia-Partial-Data' => 'navigationContext',
        'X-Inertia-Partial-Except' => 'dashboard',
    ])->assertOk()->assertJsonStructure(['props' => ['dashboard', 'guestInvitation', 'navigationContext', 'auth']])
        ->assertJsonPath('props.dashboard.wedding.state', 'ready')
        ->assertJsonPath('props.guestInvitation', null);
});

test('membership loss during dashboard projection forbids the response', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Task::factory()->for($wedding)->create();
    $changed = false;
    DB::listen(function (QueryExecuted $query) use ($membership, &$changed): void {
        if (! $changed && str_contains(strtolower($query->sql), 'from `tasks`')) {
            $changed = true;
            $membership->delete();
        }
    });
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertForbidden();
    expect($changed)->toBeTrue();
});

test('owner demotion during projection clears metadata and stale summaries', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Task::factory()->for($wedding)->create();
    $changed = false;
    DB::listen(function (QueryExecuted $query) use ($membership, &$changed): void {
        if (! $changed && str_contains(strtolower($query->sql), 'from `tasks`')) {
            $changed = true;
            $membership->update(['role' => 'member']);
        }
    });
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('guestInvitation')
            ->where('dashboard.wedding.state', 'unavailable')->where('dashboard.guests.state', 'unavailable'));
    expect($changed)->toBeTrue();
});

test('partial owner visit clears invitation after a demotion during projection', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Task::factory()->for($wedding)->create();
    $initial = $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk();
    $changed = false;
    DB::listen(function (QueryExecuted $query) use ($membership, &$changed): void {
        if (! $changed && str_contains(strtolower($query->sql), 'from `tasks`')) {
            $changed = true;
            $membership->update(['role' => 'member']);
        }
    });
    $this->get(route('weddings.show', $wedding), ['X-Inertia' => 'true', 'X-Inertia-Version' => $initial->viewData('page')['version'],
        'X-Inertia-Partial-Component' => 'project/dashboard', 'X-Inertia-Partial-Data' => 'navigationContext'])
        ->assertOk()->assertJsonStructure(['props' => ['dashboard', 'guestInvitation', 'navigationContext']])
        ->assertJsonPath('props.guestInvitation', null)->assertJsonPath('props.dashboard.wedding.state', 'unavailable');
    expect($changed)->toBeTrue();
});

test('account eligibility change during projection redirects instead of returning stale data', function (string $change, string $destination) {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Task::factory()->for($wedding)->create();
    $changed = false;
    DB::listen(function (QueryExecuted $query) use ($owner, $change, &$changed): void {
        if (! $changed && str_contains(strtolower($query->sql), 'from `tasks`')) {
            $changed = true;
            $owner->forceFill($change === 'deactivated'
                ? ['account_status' => 'deactivated', 'deactivated_at' => now()]
                : ['email_verified_at' => null])->save();
        }
    });
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertRedirect(route($destination));
    expect($changed)->toBeTrue();
})->with([
    'deactivated' => ['deactivated', 'account.reactivate.show'],
    'unverified' => ['unverified', 'verification.notice'],
]);

test('owner onboarding change during projection redirects to onboarding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Task::factory()->for($wedding)->create();
    $changed = false;
    DB::listen(function (QueryExecuted $query) use ($wedding, &$changed): void {
        if (! $changed && str_contains(strtolower($query->sql), 'from `tasks`')) {
            $changed = true;
            $wedding->forceFill(['onboarding_status' => 'incomplete'])->save();
        }
    });
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertRedirect(route('weddings.onboarding.edit', $wedding));
    expect($changed)->toBeTrue();
});

test('event capability change discards the projection and clears event navigation', function () {
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    Task::factory()->for($wedding)->create();
    $changed = false;
    DB::listen(function (QueryExecuted $query) use ($wedding, &$changed): void {
        if (! $changed && str_contains(strtolower($query->sql), 'from `tasks`')) {
            $changed = true;
            $wedding->forceFill(['status' => 'draft'])->save();
        }
    });
    $this->actingAs($member)->get(route('weddings.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('dashboard.activities.state', 'unavailable')
            ->where('dashboard.planning.state', 'unavailable')->where('navigationContext.eventsTarget', null));
    expect($changed)->toBeTrue();
});
