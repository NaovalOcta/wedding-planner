<?php

use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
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
