<?php

use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\UpdateTask;
use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function taskContext(string $role = 'owner'): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => $role]);

    return [$user, $wedding];
}

function taskInput(array $overrides = []): array
{
    return array_replace(['expected_cycle' => '1', 'title' => 'Pilih katering', 'description' => 'Menu akad', 'due_date' => '2020-01-01', 'status' => 'todo', 'priority' => 'medium'], $overrides);
}

test('owner and member read only target wedding tasks and checklist choices', function (string $role) {
    [$user, $wedding] = taskContext($role);
    $checklist = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($checklist)->create();
    Task::factory()->create();
    $this->actingAs($user)->get(route('weddings.tasks.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('project/checklist/task-manage')
            ->has('tasks', 1)->where('tasks.0.id', (string) $task->id)->has('checklists', 1)
            ->where('checklists.0.id', (string) $checklist->id)->where('checklists.0.title', $checklist->title)
            ->missing('checklists.0.name')->where('permissions.createTask', $role === 'owner'));
    $this->get(route('weddings.tasks.show', [$wedding, $task]))
        ->assertRedirect(route('weddings.tasks.index', $wedding));
    $this->get(route('weddings.tasks.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.0.permissions.update', $role === 'owner')->where('checklists.0.title', $checklist->title)->missing('checklists.0.name'));
})->with(['owner', 'member']);

test('owner creates standalone and grouped tasks with manual status and priority', function (?string $status, string $priority, bool $grouped) {
    [$user, $wedding] = taskContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $input = taskInput(['status' => $status, 'priority' => $priority, 'checklist_id' => $grouped ? (string) $checklist->id : null]);
    $response = $this->actingAs($user)->post(route('weddings.tasks.store', $wedding), $input)->assertSessionHasNoErrors();
    $task = $wedding->tasks()->sole();
    $response->assertRedirect(route('weddings.tasks.show', [$wedding, $task]));
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'wedding_id' => $wedding->id, 'checklist_id' => $grouped ? $checklist->id : null,
        'title' => 'Pilih katering', 'due_date' => '2020-01-01', 'status' => $status, 'priority' => $priority, 'completed_at' => null]);
})->with([
    ['todo', 'low', false], ['in_progress', 'medium', true], ['completed', 'high', false], ['cancelled', 'low', true],
]);

test('task partial edits preserve omitted fields and explicit null removes grouping', function () {
    [$user, $wedding] = taskContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $other = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($checklist)->create(['description' => 'Keep', 'priority' => 'high']);
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'title' => 'Edited'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'Edited', 'description' => 'Keep', 'checklist_id' => $checklist->id, 'priority' => 'high']);
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'checklist_id' => $other->id])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'checklist_id' => $other->id]);
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'checklist_id' => null, 'description' => null])->assertRedirect(route('weddings.tasks.show', [$wedding, $task]));
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'checklist_id' => null, 'description' => null, 'wedding_id' => $wedding->id]);
    $this->assertModelExists($checklist);
});

test('task deletion preserves checklist sibling and standalone tasks', function () {
    [$user, $wedding] = taskContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($checklist)->create();
    $sibling = Task::factory()->grouped($checklist)->create();
    $standalone = Task::factory()->for($wedding)->create();
    $this->actingAs($user)->delete(route('weddings.tasks.destroy', [$wedding, $task]), ['expected_cycle' => '1'])->assertRedirect(route('weddings.tasks.index', $wedding));
    $this->assertModelMissing($task);
    $this->assertModelExists($checklist);
    $this->assertModelExists($sibling);
    $this->assertModelExists($standalone);
    $this->delete(route('weddings.tasks.destroy', [$wedding, $standalone]), ['expected_cycle' => '1'])->assertRedirect(route('weddings.tasks.index', $wedding));
    $this->assertModelMissing($standalone);
});

test('member task mutations are forbidden without changing persisted state', function () {
    [$user, $wedding] = taskContext('member');
    $task = Task::factory()->for($wedding)->create();
    $original = $task->fresh()->getAttributes();
    $this->actingAs($user)->post(route('weddings.tasks.store', $wedding), taskInput())->assertForbidden();
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'status' => 'completed', 'priority' => 'high'])->assertForbidden();
    $this->delete(route('weddings.tasks.destroy', [$wedding, $task]), ['expected_cycle' => '1'])->assertForbidden();
    expect($task->fresh()->getAttributes())->toBe($original);
    expect($wedding->tasks()->count())->toBe(1);
});

test('unrelated and cross wedding task requests cannot expose or mutate children', function () {
    [$user, $wedding] = taskContext();
    $foreign = Task::factory()->create();
    $this->actingAs($user)->get(route('weddings.tasks.index', $foreign->wedding))->assertForbidden();
    $this->get(route('weddings.tasks.show', [$foreign->wedding, $foreign]))->assertForbidden();
    $this->post(route('weddings.tasks.store', $foreign->wedding), taskInput())->assertForbidden();
    $this->patch(route('weddings.tasks.update', [$foreign->wedding, $foreign]), ['expected_cycle' => '1', 'title' => 'Forged'])->assertForbidden();
    $this->delete(route('weddings.tasks.destroy', [$foreign->wedding, $foreign]), ['expected_cycle' => '1'])->assertForbidden();
    $this->get(route('weddings.tasks.show', [$wedding, $foreign]))->assertNotFound();
    $this->patch(route('weddings.tasks.update', [$wedding, $foreign]), ['expected_cycle' => '1', 'title' => 'Forged'])->assertNotFound();
    $this->delete(route('weddings.tasks.destroy', [$wedding, $foreign]), ['expected_cycle' => '1'])->assertNotFound();
    $this->get(route('weddings.tasks.show', [$wedding, 999999]))->assertNotFound();
    $this->patch(route('weddings.tasks.update', [$wedding, 999999]), ['expected_cycle' => '1', 'title' => 'Edited'])->assertNotFound();
    $this->assertModelExists($foreign);
});

test('foreign and missing checklist assignments fail on create and update', function (bool $missing) {
    [$user, $wedding] = taskContext();
    $foreign = Checklist::factory()->create();
    $task = Task::factory()->for($wedding)->create();
    $id = $missing ? 999999 : $foreign->id;
    $this->actingAs($user)->post(route('weddings.tasks.store', $wedding), taskInput(['checklist_id' => $id]))->assertSessionHasErrors('checklist_id');
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'checklist_id' => $id])->assertSessionHasErrors('checklist_id');
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'checklist_id' => null]);
    expect($wedding->tasks()->count())->toBe(1);
})->with([false, true]);

test('invalid task input is rejected on create and partial update', function (string $field, mixed $value) {
    [$user, $wedding] = taskContext();
    $task = Task::factory()->for($wedding)->create();
    $original = $task->fresh()->getAttributes();
    $this->actingAs($user)->post(route('weddings.tasks.store', $wedding), taskInput([$field => $value]))->assertSessionHasErrors($field);
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', $field => $value])->assertSessionHasErrors($field);
    expect($task->fresh()->getAttributes())->toBe($original);
    expect($wedding->tasks()->count())->toBe(1);
})->with([
    ['title', null], ['title', []], ['title', str_repeat('a', 256)],
    ['description', []], ['due_date', null], ['due_date', '2027-02-30'], ['due_date', '2027-01-01 12:00:00'],
    ['status', null], ['status', 'Completed'], ['status', 'blocked'],
    ['priority', null], ['priority', 'urgent'], ['checklist_id', 'not-an-id'],
    ['wedding_id', 999], ['completed_at', '2020-01-01 12:00:00'], ['event_id', 999],
]);

test('task create requires title date status and priority', function () {
    [$user, $wedding] = taskContext();
    $this->actingAs($user)->post(route('weddings.tasks.store', $wedding), ['expected_cycle' => '1'])->assertSessionHasErrors(['title', 'due_date', 'status', 'priority']);
    expect($wedding->tasks()->count())->toBe(0);
});

test('task actions reject stale deleted or foreign associations without partial writes', function () {
    [$user, $wedding] = taskContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $staleId = $checklist->id;
    $checklist->delete();
    $task = Task::factory()->for($wedding)->create();
    $original = $task->fresh()->getAttributes();
    expect(fn () => app(CreateTask::class)->handle($user, $wedding, taskInput(['checklist_id' => $staleId])))->toThrow(ValidationException::class);
    expect(fn () => app(UpdateTask::class)->handle($user, $wedding, $task, ['title' => 'Changed', 'checklist_id' => $staleId]))->toThrow(ValidationException::class);
    $foreign = Checklist::factory()->create();
    expect(fn () => app(CreateTask::class)->handle($user, $wedding, taskInput(['checklist_id' => $foreign->id])))->toThrow(ValidationException::class);
    $foreignTask = Task::factory()->create();
    expect(fn () => app(UpdateTask::class)->handle($user, $wedding, $foreignTask, ['title' => 'Changed']))->toThrow(ModelNotFoundException::class);
    expect($task->fresh()->getAttributes())->toBe($original);
    expect($wedding->tasks()->count())->toBe(1);
});

test('task routes enforce cancelled and deleted parent access', function (string $role, bool $deleted) {
    [$user, $wedding] = taskContext($role);
    $wedding->update(['status' => 'Cancelled']);
    $resource = Task::factory()->for($wedding)->create();
    if ($deleted) {
        $wedding->delete();
    }
    $this->actingAs($user);
    foreach (['index', 'show'] as $operation) {
        $params = $operation === 'index' ? [$wedding] : [$wedding, $resource];
        $response = $this->get(route('weddings.tasks.'.$operation, $params));
        if ($deleted) {
            $response->assertNotFound();
        } elseif ($role === 'owner') {
            $operation === 'show' ? $response->assertRedirect(route('weddings.tasks.index', $wedding)) : $response->assertOk();
        } else {
            $response->assertForbidden();
        }
    }
    $responses = [
        $this->post(route('weddings.tasks.store', $wedding), taskInput()),
        $this->patch(route('weddings.tasks.update', [$wedding, $resource]), ['expected_cycle' => '1', 'status' => 'completed']),
        $this->delete(route('weddings.tasks.destroy', [$wedding, $resource]), ['expected_cycle' => '1']),
    ];
    foreach ($responses as $response) {
        if ($deleted) {
            $response->assertNotFound();
        } else {
            $response->assertForbidden();
        }
    }
    $this->assertModelExists($resource);
})->with([['owner', false], ['member', false], ['owner', true], ['member', true]]);

test('task routes recheck dual role revocation unknown role and account gates', function () {
    [$user, $owned] = taskContext();
    $joined = Wedding::factory()->create();
    $membership = WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $joined->id]);
    $resource = Task::factory()->for($joined)->create();
    $this->actingAs($user)->post(route('weddings.tasks.store', $owned), taskInput())->assertSessionHasNoErrors();
    $this->post(route('weddings.tasks.store', $joined), taskInput())->assertForbidden();
    $this->get(route('weddings.tasks.show', [$joined, $resource]))->assertRedirect(route('weddings.tasks.index', $joined));
    $membership->delete();
    $this->get(route('weddings.tasks.show', [$joined, $resource]))->assertForbidden();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $joined->id, 'role' => 'unknown']);
    $this->get(route('weddings.tasks.index', $joined))->assertForbidden();
    $this->post(route('weddings.tasks.store', $joined), taskInput())->assertForbidden();
    $this->patch(route('weddings.tasks.update', [$joined, $resource]), ['expected_cycle' => '1', 'status' => 'completed'])->assertForbidden();
    $this->delete(route('weddings.tasks.destroy', [$joined, $resource]), ['expected_cycle' => '1'])->assertForbidden();
    $this->assertModelExists($resource);
});

test('task routes require authentication and verified active account', function () {
    $wedding = Wedding::factory()->create();
    $this->get(route('weddings.tasks.index', $wedding))->assertRedirect(route('login.owner'));
    $user = User::factory()->unverified()->create();
    WeddingMember::factory()->owner()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id]);
    $this->actingAs($user)->post(route('weddings.tasks.store', $wedding), taskInput())->assertRedirect(route('verification.notice'));
    $user->forceFill(['email_verified_at' => now(), 'account_status' => 'deactivated', 'deactivated_at' => now()])->save();
    $this->post(route('weddings.tasks.store', $wedding), taskInput())->assertRedirect(route('account.reactivate.show'));
    expect($wedding->tasks()->count())->toBe(0);
});

test('task edits preserve existing event link and ignore forged permission fields', function () {
    [$user, $wedding] = taskContext();
    $eventId = DB::table('events')->insertGetId(['wedding_id' => $wedding->id, 'title' => 'Akad', 'status' => 'draft']);
    $task = Task::factory()->for($wedding)->create(['event_id' => $eventId]);
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1',
        'title' => 'Edited', 'role' => 'member', 'owner_id' => 999, 'member_id' => 999, 'user_id' => 999,
    ])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'Edited', 'event_id' => $eventId]);
    DB::table('events')->where('id', $eventId)->delete();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'event_id' => null]);
});

test('task actions recheck revoked access and soft deleted wedding before persistence', function () {
    [$user, $wedding] = taskContext();
    $task = Task::factory()->for($wedding)->create();
    WeddingMember::query()->where('user_id', $user->id)->delete();
    expect(fn () => app(CreateTask::class)->handle($user, $wedding, taskInput()))->toThrow(AuthorizationException::class);
    expect(fn () => app(UpdateTask::class)->handle($user, $wedding, $task, ['status' => 'completed']))->toThrow(AuthorizationException::class);
    WeddingMember::factory()->owner()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id]);
    $wedding->delete();
    expect(fn () => app(CreateTask::class)->handle($user, $wedding, taskInput()))->toThrow(ModelNotFoundException::class);
    expect(fn () => app(UpdateTask::class)->handle($user, $wedding, $task, ['status' => 'completed']))->toThrow(ModelNotFoundException::class);
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'todo', 'completed_at' => null]);
});
