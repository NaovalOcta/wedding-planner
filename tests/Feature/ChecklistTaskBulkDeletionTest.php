<?php

use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

function bulkContext(string $role = 'owner'): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => $role]);

    return [$user, $wedding];
}

test('bulk task deletion preserves equal numbered checklist and unselected tasks', function () {
    [$user, $wedding] = bulkContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($checklist)->create(['id' => $checklist->id]);
    $other = Task::factory()->grouped($checklist)->create();
    $this->actingAs($user)->delete(route('weddings.tasks.bulk-destroy', $wedding), ['expected_cycle' => '1', 'ids' => [(string) $task->id]])->assertRedirect(route('weddings.tasks.index', $wedding));
    $this->assertModelMissing($task);
    $this->assertModelExists($checklist);
    $this->assertModelExists($other);
});

test('bulk checklist deletion cascades all persisted children', function () {
    [$user, $wedding] = bulkContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $children = Task::factory()->grouped($checklist)->count(51)->create();
    $this->actingAs($user)->delete(route('weddings.checklists.bulk-destroy', $wedding), ['expected_cycle' => '1', 'ids' => [(string) $checklist->id]])->assertRedirect(route('weddings.checklists.index', $wedding));
    $this->assertModelMissing($checklist);
    foreach ($children as $child) {
        $this->assertModelMissing($child);
    }
});

test('bulk deletion accepts exactly one hundred distinct resources and preserves an unselected resource', function (string $resource) {
    [$user, $wedding] = bulkContext();
    $factory = $resource === 'tasks' ? Task::factory() : Checklist::factory();
    $records = $factory->for($wedding)->count(100)->create();
    $survivor = $factory->for($wedding)->create();

    $this->actingAs($user)->delete(route('weddings.'.$resource.'.bulk-destroy', $wedding), [
        'expected_cycle' => '1',
        'ids' => $records->map(fn ($record): string => (string) $record->id)->all(),
    ])->assertRedirect(route('weddings.'.$resource.'.index', $wedding));

    foreach ($records as $record) {
        $this->assertModelMissing($record);
    }
    $this->assertModelExists($survivor);
})->with(['tasks', 'checklists']);

test('bulk validation rejects the entire selection', function (string $case) {
    [$user, $wedding] = bulkContext();
    $task = Task::factory()->for($wedding)->create();
    $ids = match ($case) {
        'empty' => [], 'duplicate' => [(string) $task->id, (string) $task->id],
        'foreign' => [(string) $task->id, (string) Task::factory()->create()->id],
        'overflow' => [(string) $task->id, '9223372036854775808'],
        'malformed' => [(string) $task->id, '01'],
        'cap' => range(1, 101),
    };
    $this->actingAs($user)->delete(route('weddings.tasks.bulk-destroy', $wedding), ['expected_cycle' => '1', 'ids' => $ids])->assertSessionHasErrors();
    $this->assertModelExists($task);
})->with(['empty', 'duplicate', 'foreign', 'overflow', 'malformed', 'cap']);

test('bulk deletion denies members and refuses corrupt checklist cascades', function () {
    [$user, $wedding] = bulkContext('member');
    $checklist = Checklist::factory()->for($wedding)->create();
    $this->actingAs($user)->delete(route('weddings.checklists.bulk-destroy', $wedding), ['expected_cycle' => '1', 'ids' => [(string) $checklist->id]])->assertForbidden();
    WeddingMember::query()->where('wedding_id', $wedding->id)->where('user_id', $user->id)->update(['role' => 'owner']);
    $foreign = Task::factory()->create(['checklist_id' => $checklist->id]);
    $this->delete(route('weddings.checklists.bulk-destroy', $wedding), ['expected_cycle' => '1', 'ids' => [(string) $checklist->id]])->assertSessionHasErrors('ids');
    $this->assertModelExists($checklist);
    $this->assertModelExists($foreign);
});

test('a refused delete rolls back the entire selected task set', function () {
    [$user,$wedding] = bulkContext();
    $tasks = Task::factory()->for($wedding)->count(2)->create();
    Event::listen('eloquent.deleting: '.Task::class, fn (Task $task): ?bool => $task->id === $tasks[1]->id ? false : null);
    $this->actingAs($user)->delete(route('weddings.tasks.bulk-destroy', $wedding), ['expected_cycle' => '1', 'ids' => $tasks->map(fn (Task $task): string => (string) $task->id)->all()])->assertServerError();
    foreach ($tasks as $task) {
        $this->assertModelExists($task);
    }
});

test('bulk requests refuse unrepresentable route wedding identities before authorization', function (string $resource) {
    [$user,$wedding] = bulkContext();
    $task = Task::factory()->for($wedding)->create();
    $unsupported = new Wedding;
    $unsupported->setRawAttributes(['id' => '9223372036854775808'], true);
    Route::bind('wedding', fn () => $unsupported);
    $this->actingAs($user)->delete(route('weddings.'.$resource.'.bulk-destroy', $wedding), ['ids' => [(string) $task->id]])->assertNotFound();
    $this->assertModelExists($task);
})->with(['checklists', 'tasks']);
