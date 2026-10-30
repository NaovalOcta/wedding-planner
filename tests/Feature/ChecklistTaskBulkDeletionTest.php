<?php

use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

function bulkDeletionContext(string $role = 'owner'): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => $role]);

    return [$user, $wedding];
}

test('task bulk deletion from checklist index returns to that wedding index', function () {
    [$user, $wedding] = bulkDeletionContext();
    $task = Task::factory()->for($wedding)->create();
    $this->actingAs($user)->withHeader('X-CTM-Origin', 'checklists.index')
        ->delete(route('weddings.tasks.bulk-destroy', $wedding), ['ids' => [$task->id]])
        ->assertRedirect(route('weddings.checklists.index', $wedding));
    $this->assertModelMissing($task);
});

test('task bulk deletion returns to the authorized checklist detail', function () {
    [$user, $wedding] = bulkDeletionContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($checklist)->create();
    $this->actingAs($user)->withHeader('X-CTM-Origin', 'checklists.show:'.$checklist->id)
        ->delete(route('weddings.tasks.bulk-destroy', $wedding), ['ids' => [$task->id]])
        ->assertRedirect(route('weddings.checklists.show', [$wedding, $checklist]));
    $this->assertModelMissing($task);
});

test('task bulk deletion rejects an invalid origin before deleting anything', function () {
    [$user, $wedding] = bulkDeletionContext();
    $task = Task::factory()->for($wedding)->create();
    $foreign = Checklist::factory()->create();
    $this->actingAs($user)->withHeader('X-CTM-Origin', 'checklists.show:'.$foreign->id)
        ->delete(route('weddings.tasks.bulk-destroy', $wedding), ['ids' => [$task->id]])
        ->assertSessionHasErrors('origin');
    $this->assertModelExists($task);
});

test('owner bulk deletion removes only selected resources in the wedding', function (string $resource, string $model) {
    [$user, $wedding] = bulkDeletionContext();
    $selected = $model::factory()->for($wedding)->count(2)->create();
    $survivor = $model::factory()->for($wedding)->create();
    $standalone = Task::factory()->for($wedding)->create();
    $grouped = $resource === 'checklists' ? Task::factory()->grouped($selected[0])->create() : null;

    $this->actingAs($user)->delete(route("weddings.{$resource}.bulk-destroy", $wedding), ['ids' => $selected->modelKeys()])
        ->assertSessionHasNoErrors()->assertRedirect(route("weddings.{$resource}.index", $wedding));

    foreach ($selected as $record) {
        $this->assertModelMissing($record);
    }
    $this->assertModelExists($survivor);
    $this->assertModelExists($standalone);
    if ($grouped !== null) {
        $this->assertModelMissing($grouped);
    }
})->with(['checklists' => ['checklists', Checklist::class], 'tasks' => ['tasks', Task::class]]);

test('member cannot bulk delete resources', function (string $resource, string $model) {
    [$user, $wedding] = bulkDeletionContext('member');
    $record = $model::factory()->for($wedding)->create();

    $this->actingAs($user)->delete(route("weddings.{$resource}.bulk-destroy", $wedding), ['ids' => [$record->id]])->assertForbidden();

    $this->assertModelExists($record);
})->with(['checklists' => ['checklists', Checklist::class], 'tasks' => ['tasks', Task::class]]);

test('nonmember cannot bulk delete resources', function (string $resource, string $model) {
    $user = User::factory()->create();
    $record = $model::factory()->create();

    $this->actingAs($user)->delete(route("weddings.{$resource}.bulk-destroy", $record->wedding_id), ['ids' => [$record->id]])->assertForbidden();

    $this->assertModelExists($record);
})->with(['checklists' => ['checklists', Checklist::class], 'tasks' => ['tasks', Task::class]]);

test('bulk deletion rejects mixed wedding ids without deleting valid selections', function (string $resource, string $model) {
    [$user, $wedding] = bulkDeletionContext();
    $local = $model::factory()->for($wedding)->create();
    $foreign = $model::factory()->create();

    $this->actingAs($user)->delete(route("weddings.{$resource}.bulk-destroy", $wedding), ['ids' => [$local->id, $foreign->id]])
        ->assertSessionHasErrors('ids.1');

    $this->assertModelExists($local);
    $this->assertModelExists($foreign);
})->with(['checklists' => ['checklists', Checklist::class], 'tasks' => ['tasks', Task::class]]);

test('bulk deletion validates selection boundaries before mutation', function (string $resource, string $case, string $error) {
    [$user, $wedding] = bulkDeletionContext();
    $model = $resource === 'checklists' ? Checklist::class : Task::class;
    $survivor = $model::factory()->for($wedding)->create();
    $ids = match ($case) {
        'empty' => [],
        'over limit' => array_fill(0, 101, $survivor->id),
        'duplicates' => [$survivor->id, $survivor->id],
        'noninteger' => ['invalid'],
    };

    $this->actingAs($user)->delete(route("weddings.{$resource}.bulk-destroy", $wedding), ['ids' => $ids])->assertSessionHasErrors($error);

    $this->assertModelExists($survivor);
})->with(['checklists', 'tasks'])->with([
    'empty' => ['empty', 'ids'], 'over limit' => ['over limit', 'ids'], 'duplicates' => ['duplicates', 'ids.0'], 'noninteger' => ['noninteger', 'ids.0'],
]);

test('owner can bulk delete exactly one hundred resources', function (string $resource, string $model) {
    [$user, $wedding] = bulkDeletionContext();
    $records = $model::factory()->for($wedding)->count(100)->create();

    $this->actingAs($user)->delete(route("weddings.{$resource}.bulk-destroy", $wedding), ['ids' => $records->modelKeys()])
        ->assertSessionHasNoErrors()->assertRedirect(route("weddings.{$resource}.index", $wedding));

    expect($wedding->{$resource}()->count())->toBe(0);
})->with(['checklists' => ['checklists', Checklist::class], 'tasks' => ['tasks', Task::class]]);

test('failed deletion rolls back every selected resource', function (string $resource, string $model) {
    [$user, $wedding] = bulkDeletionContext();
    $selected = $model::factory()->for($wedding)->count(2)->create();
    $model::deleting(fn ($record) => $record->id === $selected[1]->id ? false : null);

    $this->actingAs($user)->delete(route("weddings.{$resource}.bulk-destroy", $wedding), ['ids' => $selected->modelKeys()])->assertServerError();

    foreach ($selected as $record) {
        $this->assertModelExists($record);
    }
})->with(['checklists' => ['checklists', Checklist::class], 'tasks' => ['tasks', Task::class]]);

test('bulk checklist deletion refuses corrupt foreign task references atomically', function () {
    [$user, $wedding] = bulkDeletionContext();
    $selected = Checklist::factory()->for($wedding)->count(2)->create();
    $foreignTask = Task::factory()->create(['checklist_id' => $selected[1]->id]);
    $localTask = Task::factory()->grouped($selected[0])->create();

    $this->actingAs($user)->delete(route('weddings.checklists.bulk-destroy', $wedding), ['ids' => $selected->modelKeys()])->assertSessionHasErrors('ids');

    foreach ($selected as $checklist) {
        $this->assertModelExists($checklist);
    }
    $this->assertModelExists($foreignTask);
    $this->assertModelExists($localTask);
});
