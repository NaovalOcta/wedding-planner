<?php

use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('checklist pages resolve and expose only scoped tasks and policy controls', function (string $role) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => $role]);
    $checklist = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($checklist)->create();
    Task::factory()->for($wedding)->create();
    Task::factory()->create();

    $this->actingAs($user)->get(route('weddings.checklists.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('checklists/index', true)
            ->where('wedding.id', $wedding->id)
            ->where('checklists.0.tasks_count', 1)
            ->where('checklists.0.permissions.update', $role === 'owner')
            ->where('checklists.0.permissions.delete', $role === 'owner'));
    $this->get(route('weddings.checklists.show', [$wedding, $checklist]))
        ->assertInertia(fn (Assert $page) => $page->component('checklists/show', true)
            ->has('tasks', 1)->where('tasks.0.id', $task->id)
            ->where('tasks.0.permissions.update', $role === 'owner')
            ->where('tasks.0.permissions.delete', $role === 'owner')
            ->where('permissions.createTask', $role === 'owner')
            ->where('checklists.0.id', $checklist->id));
})->with(['owner', 'member']);

test('task pages resolve with policy controls and serialized dates', function (string $role) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => $role]);
    $task = Task::factory()->for($wedding)->create(['due_date' => '2026-10-25', 'completed_at' => null]);

    $this->actingAs($user)->get(route('weddings.tasks.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('tasks/index', true)
            ->where('tasks.0.id', $task->id)->where('tasks.0.checklist_id', null)
            ->where('tasks.0.permissions.update', $role === 'owner')
            ->where('tasks.0.permissions.delete', $role === 'owner')
            ->where('tasks.0.completed_at', null)
            ->where('tasks.0.due_date', '2026-10-25T00:00:00.000000Z'));
    $this->get(route('weddings.tasks.show', [$wedding, $task]))
        ->assertInertia(fn (Assert $page) => $page->component('tasks/show', true)
            ->where('task.id', $task->id)->where('permissions.update', $role === 'owner'));
})->with(['owner', 'member']);

test('authorized wedding dashboard supplies navigation context', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);

    $this->actingAs($user)->get(route('weddings.show', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('dashboard', true)
            ->where('wedding.id', $wedding->id));
});

test('checklist progress counts completed tasks and includes cancelled tasks in the total', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);
    $empty = Checklist::factory()->for($wedding)->create();
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->create(['status' => 'completed', 'completed_at' => null]);
    Task::factory()->grouped($checklist)->create(['status' => 'cancelled']);

    $this->actingAs($user)->get(route('weddings.checklists.show', [$wedding, $checklist]))
        ->assertInertia(fn (Assert $page) => $page->where('checklist.tasks_count', 2)
            ->where('checklist.completed_tasks_count', 1));
    $this->get(route('weddings.checklists.show', [$wedding, $empty]))
        ->assertInertia(fn (Assert $page) => $page->where('checklist.tasks_count', 0)
            ->where('checklist.completed_tasks_count', 0));
});

test('checklist summary derives status from same-wedding task statuses', function (array $statuses, string $expected) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);
    $checklist = Checklist::factory()->for($wedding)->create();
    foreach ($statuses as $status) {
        Task::factory()->grouped($checklist)->create(['status' => $status]);
    }

    foreach ([route('weddings.checklists.index', $wedding) => 'checklists.0', route('weddings.checklists.show', [$wedding, $checklist]) => 'checklist'] as $url => $prefix) {
        $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where("{$prefix}.summary.status", $expected)
            ->where("{$prefix}.tasks_count", count($statuses)));
    }
})->with([
    'empty' => [[], 'todo'],
    'todo and cancelled' => [['todo', 'cancelled'], 'todo'],
    'cancelled only' => [['cancelled', 'cancelled'], 'cancelled'],
    'terminal mixed' => [['completed', 'completed', 'cancelled'], 'completed'],
    'completed and todo' => [['completed', 'todo'], 'in_progress'],
    'in progress' => [['in_progress', 'cancelled'], 'in_progress'],
]);

test('checklist summary excludes foreign wedding tasks and derives active priority and due date', function () {
    $this->travelTo(now()->setTimezone('UTC')->setDate(2026, 10, 30)->setTime(16, 59));
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $foreignWedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->create(['status' => 'todo', 'priority' => 'high', 'due_date' => '2026-11-10']);
    Task::factory()->grouped($checklist)->create(['status' => 'in_progress', 'priority' => 'low', 'due_date' => '2026-10-29']);
    Task::factory()->grouped($checklist)->create(['status' => 'completed', 'priority' => 'medium', 'due_date' => '2026-01-01']);
    Task::factory()->grouped($checklist)->create(['wedding_id' => $foreignWedding->id, 'status' => 'completed', 'priority' => 'medium', 'due_date' => '2025-01-01']);

    $this->actingAs($user)->get(route('weddings.checklists.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page
            ->where('business_date', '2026-10-30')
            ->where('business_timezone', 'Asia/Jakarta')
            ->where('checklists.0.tasks_count', 3)
            ->where('checklists.0.completed_tasks_count', 1)
            ->where('checklists.0.summary.status', 'in_progress')
            ->where('checklists.0.summary.active_priority', 'high')
            ->where('checklists.0.summary.active_due_date', '2026-10-29')
            ->where('checklists.0.summary.priority_matches.high', true)
            ->where('checklists.0.summary.priority_matches.medium', false)
            ->where('checklists.0.summary.priority_matches.low', true)
            ->where('checklists.0.summary.has_overdue', true));
});

test('partial checklist children load all same-wedding tasks without exposing foreign children', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->count(51)->create();
    $foreign = Wedding::factory()->create();
    Task::factory()->grouped($checklist)->create(['wedding_id' => $foreign->id]);
    $this->actingAs($user);
    $url = route('weddings.checklists.index', $wedding);
    $initial = $this->get($url)->assertOk();
    expect($initial->viewData('page')['props'])->not->toHaveKey('checklistChildren');
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $initial->viewData('page')['version'], 'X-Inertia-Partial-Component' => 'checklists/index', 'X-Inertia-Partial-Data' => 'checklistChildren'];

    $this->get($url.'?checklist_id='.$checklist->id, $headers)->assertOk()
        ->assertJsonPath('props.checklistChildren.checklist_id', $checklist->id)
        ->assertJsonCount(51, 'props.checklistChildren.tasks');
    $foreignChecklist = Checklist::factory()->for($foreign)->create();
    $this->get($url.'?checklist_id='.$foreignChecklist->id, $headers)->assertNotFound();
    $this->get(route('weddings.checklists.index', $foreign).'?checklist_id='.$foreignChecklist->id, $headers)->assertForbidden();
});

test('checklist summary recomputes active due dates across Jakarta midnight and task movement', function () {
    $this->travelTo(Carbon::parse('2026-10-30 16:59:59', 'UTC'));
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $source = Checklist::factory()->for($wedding)->create();
    $destination = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($source)->create(['status' => 'todo', 'priority' => 'low', 'due_date' => '2026-10-30']);
    $this->actingAs($user);
    $url = route('weddings.checklists.show', [$wedding, $source]);

    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('business_date', '2026-10-30')->where('checklist.summary.has_overdue', false));
    $this->travelTo(Carbon::parse('2026-10-30 17:00:00', 'UTC'));
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('business_date', '2026-10-31')->where('checklist.summary.has_overdue', true));
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['checklist_id' => $destination->id, 'status' => 'completed'])->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('checklist.tasks_count', 0)->where('checklist.summary.active_priority', null)
        ->where('checklist.summary.active_due_date', null));
    $this->get(route('weddings.checklists.show', [$wedding, $destination]))->assertInertia(fn (Assert $page) => $page
        ->where('checklist.tasks_count', 1)->where('checklist.summary.status', 'completed')
        ->where('checklist.summary.active_due_date', null)->where('checklist.summary.has_overdue', false));
});

test('CTM permission props keep a constant query count as displayed resources grow', function (string $page) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->create();
    $url = match ($page) {
        'checklists/index' => route('weddings.checklists.index', $wedding),
        'checklists/show' => route('weddings.checklists.show', [$wedding, $checklist]),
        'tasks/index' => route('weddings.tasks.index', $wedding),
    };

    $this->actingAs($user);
    DB::enableQueryLog();
    try {
        DB::flushQueryLog();
        $this->get($url)->assertOk();
        $initialCount = count(DB::getQueryLog());
        if ($page === 'checklists/index') {
            Checklist::factory()->for($wedding)->count(20)->create();
        } else {
            Task::factory()->grouped($checklist)->count(20)->create();
        }
        DB::flushQueryLog();
        $this->get($url)->assertOk();

        expect(count(DB::getQueryLog()))->toBeLessThanOrEqual($initialCount + 1);
    } finally {
        DB::disableQueryLog();
    }
})->with(['checklists/index', 'checklists/show', 'tasks/index']);
