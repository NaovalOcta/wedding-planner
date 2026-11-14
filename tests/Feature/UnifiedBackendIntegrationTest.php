<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Checklist;
use App\Models\Expense;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

test('authentication entry preserves contextual Budget and Checklist permissions across Weddings', function (string $entry) {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create();
    $joined = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    WeddingMember::factory()->for($user)->for($joined)->create();
    $budget = Budget::factory()->for($joined)->create();
    $checklist = Checklist::factory()->for($joined)->create();
    $task = Task::factory()->grouped($checklist)->create();

    $this->get(route('login.'.$entry));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route($entry === 'owner' ? 'weddings.show' : 'dashboard', $entry === 'owner' ? $owned : []))
        ->assertSessionHas('authentication_entry.handoff.entry', $entry);
    $this->get(route('dashboard'))->assertRedirect(route($entry === 'owner' ? 'weddings.show' : 'invited-projects.index', $entry === 'owner' ? $owned : []))
        ->assertSessionHas('authentication_entry.handoff.entry', $entry);
    $this->get(route($entry === 'owner' ? 'weddings.show' : 'invited-projects.index', $entry === 'owner' ? $owned : []))
        ->assertOk()->assertSessionMissing('authentication_entry.handoff');

    $this->get(route('weddings.budgets.show', [$joined, $budget]))
        ->assertInertia(fn (Assert $page) => $page->component('project/budget/budget-manage')->where('budget.permissions.update', false));
    $this->get(route('weddings.tasks.show', [$joined, $task]))->assertRedirect(route('weddings.tasks.index', $joined));
    $this->get(route('weddings.tasks.index', $joined))->assertInertia(fn (Assert $page) => $page->component('project/checklist/task-manage')->where('tasks.0.permissions.update', false));
    $this->patch(route('weddings.budgets.update', [$joined, $budget]), ['expected_cycle' => '1', 'name' => 'Forged'])->assertForbidden();
    $this->patch(route('weddings.checklists.update', [$joined, $checklist]), ['expected_cycle' => '1', 'title' => 'Forged'])->assertForbidden();
    $this->patch(route('weddings.tasks.update', [$joined, $task]), ['expected_cycle' => '1', 'title' => 'Forged'])->assertForbidden();
    $this->get(route('weddings.budgets.show', [$owned, $budget]))->assertNotFound();
    $this->get(route('weddings.tasks.show', [$owned, $task]))->assertNotFound();
    $this->post(route('weddings.budgets.store', $owned), ['expected_cycle' => '1', 'name' => 'Owned budget', 'estimated_amount' => 100, 'custom_category_name' => 'Owned category'])
        ->assertSessionHasNoErrors();
    $this->post(route('weddings.checklists.store', $owned), ['expected_cycle' => '1', 'title' => 'Owned checklist', 'description' => 'Owned preparation'])
        ->assertSessionHasNoErrors();

    expect($owned->budgets()->count())->toBe(1);
    expect($owned->checklists()->count())->toBe(1);
    expect($budget->fresh()->name)->not->toBe('Forged');
    expect($checklist->fresh()->title)->not->toBe('Forged');
    expect($task->fresh()->title)->not->toBe('Forged');
    $this->assertDatabaseCount('wedding_members', 2);
})->with(['owner', 'member']);

test('membership leave or revocation immediately removes Budget and Task access without changing owned access', function (bool $leave) {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create();
    $joined = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $membership = WeddingMember::factory()->for($user)->for($joined)->create();
    $budget = Budget::factory()->for($joined)->create();
    $checklist = Checklist::factory()->for($joined)->create();
    $task = Task::factory()->grouped($checklist)->create();
    $this->actingAs($user)->get(route('weddings.budgets.show', [$joined, $budget]))->assertOk();
    $this->get(route('weddings.tasks.show', [$joined, $task]))->assertRedirect(route('weddings.tasks.index', $joined));

    if ($leave) {
        $this->delete(route('weddings.membership.destroy', $joined), ['expected_cycle' => '1'])->assertRedirect();
    } else {
        $membership->delete();
    }

    $this->withSession(['url.intended' => route('weddings.show', $joined), 'authentication_entry.handoff' => ['entry' => 'member', 'user_id' => $user->id]]);
    $this->get(route('weddings.budgets.show', [$joined, $budget]))->assertForbidden();
    $this->get(route('weddings.checklists.show', [$joined, $checklist]))->assertForbidden();
    $this->get(route('weddings.tasks.show', [$joined, $task]))->assertForbidden();
    $this->patch(route('weddings.budgets.update', [$joined, $budget]), ['expected_cycle' => '1', 'name' => 'Forged', 'role' => 'owner', 'wedding_id' => $owned->id])->assertForbidden();
    $this->patch(route('weddings.tasks.update', [$joined, $task]), ['expected_cycle' => '1', 'title' => 'Forged', 'role' => 'owner'])->assertForbidden();
    $this->get(route('invited-projects.show', $joined))->assertForbidden();
    $this->get(route('weddings.budgets.index', $owned))->assertOk();
    $this->get(route('weddings.tasks.index', $owned))->assertOk();
    $this->assertModelMissing($membership);
    $this->assertDatabaseHas('wedding_members', ['user_id' => $user->id, 'wedding_id' => $owned->id, 'role' => 'owner']);
})->with(['leave' => [true], 'persisted revocation' => [false]]);

test('account deletion atomically handles the combined financial planning invitation and photo aggregate', function (bool $automatic, bool $fail) {
    $this->freezeSecond();
    Storage::fake('public');
    config(['queue.connections.database.after_commit' => true]);
    $path = 'profile-photos/'.str_repeat('u', 40).'.jpg';
    Storage::disk('public')->put($path, 'integration fixture photo');
    $user = User::factory()->deactivatedAt(now('UTC')->subDays(31))->create(['profile_photo' => $path]);
    $other = User::factory()->create();
    $owned = Wedding::factory()->create();
    $foreign = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    WeddingMember::factory()->owner()->for($other)->for($foreign)->create();
    $foreignMembership = WeddingMember::factory()->for($user)->for($foreign)->create();
    $global = BudgetCategory::factory()->create();
    $category = BudgetCategory::factory()->custom($owned)->create();
    $budget = Budget::factory()->for($owned)->for($category)->create();
    $expense = Expense::factory()->for($budget)->create();
    $checklist = Checklist::factory()->for($owned)->create();
    $grouped = Task::factory()->grouped($checklist)->create();
    $standalone = Task::factory()->for($owned)->create();
    $invitation = WeddingInvitation::factory()->for($owned)->create(['invited_by_user_id' => $user->id, 'invited_user_id' => $other->id]);
    $foreignCategory = BudgetCategory::factory()->custom($foreign)->create();
    $foreignBudget = Budget::factory()->for($foreign)->for($foreignCategory)->create();
    $foreignExpense = Expense::factory()->for($foreignBudget)->create();
    $foreignChecklist = Checklist::factory()->for($foreign)->create();
    $foreignTask = Task::factory()->grouped($foreignChecklist)->create();
    $foreignInvitation = WeddingInvitation::factory()->for($foreign)->create(['invited_by_user_id' => $other->id, 'invited_user_id' => $other->id]);
    DB::table('sessions')->insert(['id' => 'unified-target-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $delete = fn (): bool => $automatic
        ? app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at'))
        : app(PermanentlyDeleteAccount::class)->handle($user);
    $ownedModels = [$user, $owned, $category, $budget, $expense, $checklist, $grouped, $standalone, $invitation, $foreignMembership];

    if ($fail) {
        $event = 'eloquent.deleting: '.User::class;
        Event::listen($event, static function (): never {
            throw new RuntimeException('Injected unified deletion failure');
        });
        try {
            expect($delete)->toThrow(RuntimeException::class, 'Injected unified deletion failure');
        } finally {
            Event::forget($event);
        }
        foreach ($ownedModels as $model) {
            $this->assertModelExists($model);
        }
        $this->assertDatabaseHas('sessions', ['id' => 'unified-target-session']);
        expect(DB::table('jobs')->where('queue', 'account-profile-photo-cleanup')->count())->toBe(0);
    } else {
        expect($delete())->toBeTrue();
        foreach ($ownedModels as $model) {
            $this->assertModelMissing($model);
        }
        $this->assertDatabaseMissing('sessions', ['id' => 'unified-target-session']);
        expect(DB::table('jobs')->where('queue', 'account-profile-photo-cleanup')->count())->toBe(1);
    }

    foreach ([$other, $foreign, $foreignCategory, $foreignBudget, $foreignExpense, $foreignChecklist, $foreignTask, $foreignInvitation, $global] as $model) {
        $this->assertModelExists($model);
    }
    Storage::disk('public')->assertExists($path);
})->with([
    'manual success' => [false, false],
    'automatic success' => [true, false],
    'manual rollback' => [false, true],
    'automatic rollback' => [true, true],
]);

test('Wedding synchronization and UTC account retention preserve financial and Task state at the Jakarta boundary', function () {
    $this->travelTo(Carbon::parse('2026-10-16 17:01:00', 'UTC'));
    $boundary = User::factory()->deactivatedAt(now('UTC')->subDays(30))->create();
    $expired = User::factory()->deactivatedAt(now('UTC')->subDays(30)->subSecond())->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning', 'wedding_date' => '2026-10-17', 'wedding_end_date' => '2026-10-17']);
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->create();
    $task = Task::factory()->for($wedding)->create(['status' => 'completed', 'completed_at' => now()->subDay(), 'priority' => 'high']);
    $before = [$budget->fresh()->getAttributes(), $expense->fresh()->getAttributes(), $task->fresh()->getAttributes()];

    $this->artisan('weddings:sync-lifecycle')->assertSuccessful();
    $this->artisan('accounts:delete-expired')->assertSuccessful();

    expect($wedding->fresh()->status)->toBe('In Progress');
    expect($boundary->fresh()->mayReactivate())->toBeTrue();
    $this->assertModelMissing($expired);
    expect([$budget->fresh()->getAttributes(), $expense->fresh()->getAttributes(), $task->fresh()->getAttributes()])->toBe($before);
});

test('account deletion refuses corrupt foreign Task grouping and rolls back the photo cleanup job', function (bool $automatic) {
    Storage::fake('public');
    config(['queue.connections.database.after_commit' => true]);
    $path = 'profile-photos/'.str_repeat('c', 40).'.jpg';
    Storage::disk('public')->put($path, 'corruption fixture photo');
    $user = User::factory()->deactivatedAt(now('UTC')->subDays(31))->create(['profile_photo' => $path]);
    $owned = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $checklist = Checklist::factory()->for($owned)->create();
    $ownedTask = Task::factory()->grouped($checklist)->create();
    $foreignTask = Task::factory()->create(['checklist_id' => $checklist->id]);
    $category = BudgetCategory::factory()->custom($owned)->create();
    $budget = Budget::factory()->for($owned)->for($category)->create();
    $expense = Expense::factory()->for($budget)->create();
    DB::table('sessions')->insert(['id' => 'corrupt-grouping-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    expect(fn () => $automatic
        ? app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at'))
        : app(PermanentlyDeleteAccount::class)->handle($user))->toThrow(ValidationException::class);

    foreach ([$user, $owned, $checklist, $ownedTask, $foreignTask, $category, $budget, $expense] as $model) {
        $this->assertModelExists($model);
    }
    $this->assertDatabaseHas('sessions', ['id' => 'corrupt-grouping-session']);
    expect(DB::table('jobs')->where('queue', 'account-profile-photo-cleanup')->count())->toBe(0);
    Storage::disk('public')->assertExists($path);
})->with(['manual' => [false], 'automatic' => [true]]);
