<?php

use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

function originContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);

    return [$user, $wedding];
}

test('finite mutation origins return to the requested authorized collection', function (string $origin) {
    [$user, $wedding] = originContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($checklist)->create();
    $header = $origin === 'checklists.show' ? $origin.':'.$checklist->id : $origin;
    $route = 'weddings.'.$origin;
    $this->actingAs($user)->withHeader('X-CTM-Origin', $header)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'title' => 'Updated'])
        ->assertRedirect(route($route, $origin === 'checklists.show' ? [$wedding, $checklist] : [$wedding]));
    expect($task->fresh()->title)->toBe('Updated');
})->with(['checklists.index', 'checklists.show', 'tasks.index']);

test('invalid or foreign mutation origins fail before a write', function (string $origin) {
    [$user, $wedding] = originContext();
    $task = Task::factory()->for($wedding)->create();
    $original = $task->fresh()->getAttributes();
    if ($origin === 'foreign') {
        $origin = 'checklists.show:'.Checklist::factory()->create()->id;
    }
    $this->actingAs($user)->withHeader('X-CTM-Origin', $origin)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'title' => 'Forged'])->assertSessionHasErrors('origin');
    expect($task->fresh()->getAttributes())->toBe($original);
})->with(['https://example.com', 'tasks.show:1', 'checklists.show:01', 'checklists.show:9223372036854775808', 'foreign']);

test('deleting the origin checklist returns to its wedding checklist index', function () {
    [$user, $wedding] = originContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $this->actingAs($user)->withHeader('X-CTM-Origin', 'checklists.show:'.$checklist->id)
        ->delete(route('weddings.checklists.destroy', [$wedding, $checklist]), ['expected_cycle' => '1'])->assertRedirect(route('weddings.checklists.index', $wedding));
    $this->assertModelMissing($checklist);
});
