<?php

use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

function checklistContext(string $role = 'owner'): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => $role]);

    return [$user, $wedding];
}

test('owner and member read scoped checklist props and current task counts', function (string $role) {
    [$user, $wedding] = checklistContext($role);
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->count(2)->create();
    Checklist::factory()->create();

    $this->actingAs($user)->get(route('weddings.checklists.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('project/checklist/checklist-manage')
            ->has('checklists', 1)->where('checklists.0.id', (string) $checklist->id)
            ->where('checklists.0.title', $checklist->title)->missing('checklists.0.name')
            ->where('checklists.0.tasks_count', 2)->where('permissions.createChecklist', $role === 'owner'));
    $this->get(route('weddings.checklists.show', [$wedding, $checklist]))
        ->assertInertia(fn (Assert $page) => $page->component('project/checklist/checklist-manage')
            ->where('checklists.0.id', (string) $checklist->id)->where('checklists.0.tasks_count', 2)
            ->where('checklists.0.title', $checklist->title)->missing('checklists.0.name')
            ->where('checklists.0.permissions.delete', $role === 'owner'));
})->with(['owner', 'member']);

test('owner creates updates and deletes an empty checklist', function () {
    [$user, $wedding] = checklistContext();
    $this->actingAs($user)->post(route('weddings.checklists.store', $wedding), ['expected_cycle' => '1', 'title' => 'Akad', 'description' => 'Persiapan'])
        ->assertSessionHasNoErrors();
    $checklist = $wedding->checklists()->sole();
    $this->assertDatabaseHas('checklists', ['id' => $checklist->id, 'wedding_id' => $wedding->id, 'title' => 'Akad']);
    $this->patch(route('weddings.checklists.update', [$wedding, $checklist]), ['expected_cycle' => '1', 'title' => 'Resepsi'])
        ->assertRedirect(route('weddings.checklists.show', [$wedding, $checklist]));
    $this->assertDatabaseHas('checklists', ['id' => $checklist->id, 'title' => 'Resepsi', 'description' => 'Persiapan']);
    $this->delete(route('weddings.checklists.destroy', [$wedding, $checklist]), ['expected_cycle' => '1'])->assertRedirect(route('weddings.checklists.index', $wedding));
    $this->assertModelMissing($checklist);
});

test('checklist deletion uses persisted grouping and preserves unrelated tasks', function () {
    [$user, $wedding] = checklistContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $grouped = Task::factory()->grouped($checklist)->create();
    $standalone = Task::factory()->for($wedding)->create();
    $other = Checklist::factory()->for($wedding)->create();
    $sibling = Task::factory()->grouped($other)->create();
    $foreign = Task::factory()->create();

    $this->actingAs($user)->delete(route('weddings.checklists.destroy', [$wedding, $checklist]), ['expected_cycle' => '1', 'tasks_count' => 0])
        ->assertRedirect(route('weddings.checklists.index', $wedding));
    $this->assertModelMissing($checklist);
    $this->assertModelMissing($grouped);
    foreach ([$standalone, $sibling, $foreign] as $task) {
        $this->assertModelExists($task);
    }
});

test('checklist deletion refuses corrupt foreign Wedding Task references before cascading', function () {
    [$user, $wedding] = checklistContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $ownedTask = Task::factory()->grouped($checklist)->create();
    $foreignTask = Task::factory()->create(['checklist_id' => $checklist->id]);

    $this->actingAs($user)->delete(route('weddings.checklists.destroy', [$wedding, $checklist]), ['expected_cycle' => '1'])
        ->assertSessionHasErrors('checklist');

    foreach ([$checklist, $ownedTask, $foreignTask] as $model) {
        $this->assertModelExists($model);
    }
});

test('checklist mutations deny member without changing data', function () {
    [$user, $wedding] = checklistContext('member');
    $checklist = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($checklist)->create();
    $original = $checklist->fresh()->getAttributes();

    $this->actingAs($user)->post(route('weddings.checklists.store', $wedding), ['expected_cycle' => '1', 'title' => 'Forged', 'description' => 'Forged'])->assertForbidden();
    $this->patch(route('weddings.checklists.update', [$wedding, $checklist]), ['expected_cycle' => '1', 'title' => 'Forged'])->assertForbidden();
    $this->delete(route('weddings.checklists.destroy', [$wedding, $checklist]), ['expected_cycle' => '1'])->assertForbidden();
    expect($checklist->fresh()->getAttributes())->toBe($original);
    expect($wedding->checklists()->count())->toBe(1);
    $this->assertModelExists($task);
});

test('unrelated checklist reads and cross wedding child requests are denied', function () {
    [$user, $wedding] = checklistContext();
    $foreign = Checklist::factory()->create();
    $this->actingAs($user)->get(route('weddings.checklists.index', $foreign->wedding))->assertForbidden();
    $this->get(route('weddings.checklists.show', [$foreign->wedding, $foreign]))->assertForbidden();
    $this->get(route('weddings.checklists.show', [$wedding, $foreign]))->assertNotFound();
    $this->patch(route('weddings.checklists.update', [$wedding, $foreign]), ['expected_cycle' => '1', 'title' => 'Forged'])->assertNotFound();
    $this->delete(route('weddings.checklists.destroy', [$wedding, $foreign]), ['expected_cycle' => '1'])->assertNotFound();
    $this->get(route('weddings.checklists.show', [$wedding, 999999]))->assertNotFound();
    $this->assertModelExists($foreign);
});

test('invalid checklist data and forged ownership are rejected without mutation', function (array $data, array $errors) {
    [$user, $wedding] = checklistContext();
    $this->actingAs($user)->post(route('weddings.checklists.store', $wedding), [...$data, 'expected_cycle' => '1'])->assertSessionHasErrors($errors);
    expect($wedding->checklists()->count())->toBe(0);
})->with([
    [[], ['title', 'description']],
    [['name' => 'Legacy name', 'description' => 'Text'], ['title']],
    [['title' => str_repeat('a', 256), 'description' => 'Text'], ['title']],
    [['title' => [], 'description' => []], ['title', 'description']],
    [['title' => 'Akad', 'description' => null], ['description']],
    [['title' => 'Akad', 'description' => 'Text', 'wedding_id' => 999], ['wedding_id']],
]);

test('checklist update cannot change ownership or clear required values', function () {
    [$user, $wedding] = checklistContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $original = $checklist->fresh()->getAttributes();
    $this->actingAs($user)->patch(route('weddings.checklists.update', [$wedding, $checklist]), ['expected_cycle' => '1', 'wedding_id' => 999, 'title' => null, 'description' => null])
        ->assertSessionHasErrors(['wedding_id', 'title', 'description']);
    expect($checklist->fresh()->getAttributes())->toBe($original);
});

test('checklist routes enforce cancelled and deleted parent access', function (string $role, bool $deleted) {
    [$user, $wedding] = checklistContext($role);
    $wedding->update(['status' => 'Cancelled']);
    $resource = Checklist::factory()->for($wedding)->create();
    if ($deleted) {
        $wedding->delete();
    }
    $this->actingAs($user);
    foreach (['index', 'show'] as $operation) {
        $params = $operation === 'index' ? [$wedding] : [$wedding, $resource];
        $response = $this->get(route('weddings.checklists.'.$operation, $params));
        if ($deleted) {
            $response->assertNotFound();
        } elseif ($role === 'owner') {
            $response->assertOk();
        } else {
            $response->assertForbidden();
        }
    }
    $responses = [
        $this->post(route('weddings.checklists.store', $wedding), ['expected_cycle' => '1', 'title' => 'New', 'description' => 'New']),
        $this->patch(route('weddings.checklists.update', [$wedding, $resource]), ['expected_cycle' => '1', 'title' => 'Changed']),
        $this->delete(route('weddings.checklists.destroy', [$wedding, $resource]), ['expected_cycle' => '1']),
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

test('checklist routes recheck dual role revocation unknown role and account gates', function () {
    [$user, $owned] = checklistContext();
    $joined = Wedding::factory()->create();
    $membership = WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $joined->id]);
    $resource = Checklist::factory()->for($joined)->create();
    $this->actingAs($user)->post(route('weddings.checklists.store', $owned), ['expected_cycle' => '1', 'title' => 'New', 'description' => 'New'])->assertSessionHasNoErrors();
    $this->post(route('weddings.checklists.store', $joined), ['expected_cycle' => '1', 'title' => 'New', 'description' => 'New'])->assertForbidden();
    $this->get(route('weddings.checklists.show', [$joined, $resource]))->assertOk();
    $membership->delete();
    $this->get(route('weddings.checklists.show', [$joined, $resource]))->assertForbidden();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $joined->id, 'role' => 'unknown']);
    $this->get(route('weddings.checklists.index', $joined))->assertForbidden();
    $this->post(route('weddings.checklists.store', $joined), ['expected_cycle' => '1', 'title' => 'New', 'description' => 'New'])->assertForbidden();
    $this->patch(route('weddings.checklists.update', [$joined, $resource]), ['expected_cycle' => '1', 'title' => 'Changed'])->assertForbidden();
    $this->delete(route('weddings.checklists.destroy', [$joined, $resource]), ['expected_cycle' => '1'])->assertForbidden();
    $this->assertModelExists($resource);
});

test('checklist routes require authentication and verified active account', function () {
    $wedding = Wedding::factory()->create();
    $this->get(route('weddings.checklists.index', $wedding))->assertRedirect(route('login.owner'));
    $user = User::factory()->unverified()->create();
    WeddingMember::factory()->owner()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id]);
    $this->actingAs($user)->post(route('weddings.checklists.store', $wedding), ['expected_cycle' => '1', 'title' => 'New', 'description' => 'New'])->assertRedirect(route('verification.notice'));
    $user->forceFill(['email_verified_at' => now(), 'account_status' => 'deactivated', 'deactivated_at' => now()])->save();
    $this->post(route('weddings.checklists.store', $wedding), ['expected_cycle' => '1', 'title' => 'New', 'description' => 'New'])->assertRedirect(route('account.reactivate.show'));
    expect($wedding->checklists()->count())->toBe(0);
});
