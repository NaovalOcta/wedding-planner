<?php

use App\Actions\WeddingVendors\BuildWeddingVendorDeletionFingerprints;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Checklist;
use App\Models\Expense;
use App\Models\RecurrenceGroup;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Support\SessionKey;

/** @return array{User, Wedding} */
function staleCycleOwnerContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);

    return [$user, $wedding->fresh()];
}

test('stale cycle refuses a budget creation and persists nothing', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $category = BudgetCategory::factory()->create();

    $this->actingAs($user)->postJson(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Venue', 'estimated_amount' => 1000, 'budget_category_id' => $category->id,
    ])->assertStatus(409);

    expect($wedding->budgets()->count())->toBe(0);
});

test('an inertia stale budget edit returns to the same page with a form error and no success', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['name' => 'Original']);
    $target = route('weddings.budgets.show', [$wedding, $budget]);

    $this->actingAs($user)->from($target)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Error-Bag' => 'budgetEdit'])
        ->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1', 'name' => 'Unsaved draft'])
        ->assertStatus(303)->assertRedirect($target)
        ->assertSessionHasErrors('expected_cycle')
        ->assertSessionHas(SessionKey::FLASH_DATA.'.toast.type', 'error')
        ->assertSessionMissing('_old_input');

    $this->withCookie(config('session.cookie'), session()->getId())
        ->withHeader('X-Inertia-Version', app(HandleInertiaRequests::class)->version(request()) ?? '')
        ->get($target)->assertOk()
        ->assertJsonPath('props.errors.budgetEdit.expected_cycle', 'The planning cycle has changed. Reload before trying again.')
        ->assertJsonPath('props.navigationContext.planningCycleVersion', '2');
    expect($budget->fresh()->name)->toBe('Original');
});

test('an inertia stale appointment write uses a scoped fallback for an untrusted return page', function (string $origin) {
    [$user, $wedding] = staleCycleOwnerContext();
    $appointment = Appointment::factory()->for($wedding)->create(['title' => 'Original']);
    $previous = match ($origin) {
        'foreign wedding' => route('weddings.appointments.index', Wedding::factory()->create()),
        'external origin' => 'https://elsewhere.example.test/weddings/'.$wedding->id.'/appointments',
    };

    $this->actingAs($user)->from($previous)->withHeader('X-Inertia', 'true')
        ->patch(route('weddings.appointments.update', [$wedding, $appointment]), ['expected_cycle' => '1', 'title' => 'Draft'])
        ->assertStatus(303)->assertRedirect(route('weddings.appointments.index', $wedding))
        ->assertSessionHasErrors('expected_cycle');
    expect($appointment->fresh()->title)->toBe('Original');
})->with(['foreign wedding', 'external origin']);

test('a json stale budget edit returns only the conflict message', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['name' => 'Original']);

    $this->actingAs($user)->patchJson(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1', 'name' => 'Draft'])
        ->assertConflict()->assertExactJson(['message' => 'The planning cycle has changed.']);
    expect($budget->fresh()->name)->toBe('Original');
});

test('an inertia current cycle budget edit persists normally', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['name' => 'Original']);

    $this->actingAs($user)->withHeader('X-Inertia', 'true')
        ->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '2', 'name' => 'Saved'])
        ->assertRedirect(route('weddings.budgets.show', [$wedding, $budget]))->assertSessionHasNoErrors();
    expect($budget->fresh()->name)->toBe('Saved');
});

test('missing and malformed epochs are rejected before updating a budget', function (array $cycle) {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['name' => 'Original']);

    $this->actingAs($user)->patchJson(route('weddings.budgets.update', [$wedding, $budget]), ['name' => 'Draft', ...$cycle])
        ->assertUnprocessable()->assertJsonValidationErrors('expected_cycle');
    expect($budget->fresh()->name)->toBe('Original');
})->with(['missing' => [[]], 'malformed' => [['expected_cycle' => '01']]]);

test('inertia budget edits still deny unauthorized actors and foreign children', function (string $scope) {
    [$owner, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['name' => 'Original']);
    $actor = $scope === 'foreign child' ? $owner : User::factory()->create();
    if ($scope === 'member') {
        WeddingMember::factory()->for($actor)->for($wedding)->create(['role' => 'member']);
    }
    $parent = $scope === 'foreign child' ? Wedding::factory()->create() : $wedding;

    $this->actingAs($actor)->withHeader('X-Inertia', 'true')
        ->patch(route('weddings.budgets.update', [$parent, $budget]), ['expected_cycle' => '1', 'name' => 'Draft'])
        ->assertStatus($scope === 'foreign child' ? 404 : 403)->assertSessionHasNoErrors();
    expect($budget->fresh()->name)->toBe('Original');
})->with(['member', 'outsider', 'foreign child']);

test('stale cycle refuses a budget update and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['name' => 'Original']);

    $this->actingAs($user)->patchJson(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1', 'name' => 'Changed'])
        ->assertStatus(409);

    expect($budget->fresh()->name)->toBe('Original');
});

test('stale cycle refuses a budget deletion and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create();

    $this->actingAs($user)->deleteJson(route('weddings.budgets.destroy', [$wedding, $budget]), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect(Budget::query()->whereKey($budget->id)->exists())->toBeTrue();
});

test('stale cycle refuses a budget bulk deletion and preserves the rows', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create();

    $this->actingAs($user)->deleteJson(route('weddings.budgets.bulk-destroy', $wedding), ['expected_cycle' => '1', 'budget_ids' => [(string) $budget->id]])
        ->assertStatus(409);

    expect(Budget::query()->whereKey($budget->id)->exists())->toBeTrue();
});

test('stale cycle refuses a budget category update and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Original music']);

    $this->actingAs($user)->patchJson(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => 'Changed music'])
        ->assertStatus(409);

    expect($category->fresh()->name)->toBe('Original music');
});

test('stale cycle refuses a budget category deletion and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Keep music']);

    $this->actingAs($user)->deleteJson(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect(BudgetCategory::query()->whereKey($category->id)->exists())->toBeTrue();
});

test('stale cycle refuses an expense creation and persists nothing', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['estimated_amount' => 50000000]);

    $this->actingAs($user)->postJson(route('weddings.budgets.expenses.store', [$wedding, $budget]), ['expected_cycle' => '1',
        'name' => 'Invoice', 'paid_amount' => '0', 'amount' => 100,
        'expense_date' => '2030-01-01', 'description' => 'Invoice',
    ])->assertStatus(409);

    expect($budget->expenses()->count())->toBe(0);
});

test('stale cycle refuses an expense update and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['estimated_amount' => 50000000]);
    $expense = Expense::factory()->for($budget)->create(['amount' => '100']);

    $this->actingAs($user)->patchJson(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => '200'])
        ->assertStatus(409);

    expect($expense->fresh()->amount)->toBe('100');
});

test('stale cycle refuses an expense deletion and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['estimated_amount' => 50000000]);
    $expense = Expense::factory()->for($budget)->create();

    $this->actingAs($user)->deleteJson(route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect(Expense::query()->whereKey($expense->id)->exists())->toBeTrue();
});

test('stale cycle refuses a vendor creation and persists nothing', function () {
    [$user, $wedding] = staleCycleOwnerContext();

    $this->actingAs($user)->postJson(route('weddings.vendors.store', $wedding), ['expected_cycle' => '1', 'vendor_name' => 'Gedung Melati'])
        ->assertStatus(409);

    expect($wedding->weddingVendors()->count())->toBe(0);
});

test('stale cycle refuses a vendor update and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $vendor = WeddingVendor::factory()->for($wedding)->create(['vendor_name' => 'Original']);

    $this->actingAs($user)->patchJson(route('weddings.vendors.update', [$wedding, $vendor]), ['expected_cycle' => '1', 'vendor_name' => 'Changed'])
        ->assertStatus(409);

    expect($vendor->fresh()->vendor_name)->toBe('Original');
});

test('stale cycle refuses a vendor deletion and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $fingerprint = app(BuildWeddingVendorDeletionFingerprints::class)->handle(
        $wedding,
        new Collection([$vendor]),
    )[(string) $vendor->id];

    $this->actingAs($user)->deleteJson(route('weddings.vendors.destroy', [$wedding, $vendor]), [
        'expected_cycle' => '1',
        'confirmed' => true,
        'deletion_fingerprint' => $fingerprint,
    ])
        ->assertStatus(409);

    expect(WeddingVendor::query()->whereKey($vendor->id)->exists())->toBeTrue();
});

test('stale cycle refuses a vendor bulk deletion and preserves the rows', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $fingerprints = app(BuildWeddingVendorDeletionFingerprints::class)->handle(
        $wedding,
        new Collection([$vendor]),
    );

    $this->actingAs($user)->deleteJson(route('weddings.vendors.bulk-destroy', $wedding), [
        'expected_cycle' => '1',
        'ids' => [(string) $vendor->id],
        'deletion_fingerprints' => $fingerprints,
        'confirmed' => true,
    ])
        ->assertStatus(409);

    expect(WeddingVendor::query()->whereKey($vendor->id)->exists())->toBeTrue();
});

test('stale cycle refuses a checklist creation and persists nothing', function () {
    [$user, $wedding] = staleCycleOwnerContext();

    $this->actingAs($user)->postJson(route('weddings.checklists.store', $wedding), ['expected_cycle' => '1', 'title' => 'Akad', 'description' => 'Persiapan'])
        ->assertStatus(409);

    expect($wedding->checklists()->count())->toBe(0);
});

test('stale cycle refuses a checklist update and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $checklist = Checklist::factory()->for($wedding)->create(['title' => 'Original']);

    $this->actingAs($user)->patchJson(route('weddings.checklists.update', [$wedding, $checklist]), ['expected_cycle' => '1', 'title' => 'Resepsi'])
        ->assertStatus(409);

    expect($checklist->fresh()->title)->toBe('Original');
});

test('stale cycle refuses a checklist deletion and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $checklist = Checklist::factory()->for($wedding)->create();

    $this->actingAs($user)->deleteJson(route('weddings.checklists.destroy', [$wedding, $checklist]), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect(Checklist::query()->whereKey($checklist->id)->exists())->toBeTrue();
});

test('stale cycle refuses a checklist bulk deletion and preserves the rows', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $checklist = Checklist::factory()->for($wedding)->create();

    $this->actingAs($user)->deleteJson(route('weddings.checklists.bulk-destroy', $wedding), ['expected_cycle' => '1', 'ids' => [(string) $checklist->id]])
        ->assertStatus(409);

    expect(Checklist::query()->whereKey($checklist->id)->exists())->toBeTrue();
});

test('stale cycle refuses a task creation and persists nothing', function () {
    [$user, $wedding] = staleCycleOwnerContext();

    $this->actingAs($user)->postJson(route('weddings.tasks.store', $wedding), ['expected_cycle' => '1',
        'title' => 'Pilih katering', 'due_date' => '2030-01-01', 'status' => 'todo', 'priority' => 'medium',
    ])->assertStatus(409);

    expect($wedding->tasks()->count())->toBe(0);
});

test('stale cycle refuses a task update and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $task = Task::factory()->for($wedding)->create(['title' => 'Original']);

    $this->actingAs($user)->patchJson(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'title' => 'Changed'])
        ->assertStatus(409);

    expect($task->fresh()->title)->toBe('Original');
});

test('stale cycle refuses a task deletion and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $task = Task::factory()->for($wedding)->create();

    $this->actingAs($user)->deleteJson(route('weddings.tasks.destroy', [$wedding, $task]), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect(Task::query()->whereKey($task->id)->exists())->toBeTrue();
});

test('stale cycle refuses a task bulk deletion and preserves the rows', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $task = Task::factory()->for($wedding)->create();

    $this->actingAs($user)->deleteJson(route('weddings.tasks.bulk-destroy', $wedding), ['expected_cycle' => '1', 'ids' => [(string) $task->id]])
        ->assertStatus(409);

    expect(Task::query()->whereKey($task->id)->exists())->toBeTrue();
});

test('stale cycle refuses an appointment creation and persists nothing', function () {
    [$user, $wedding] = staleCycleOwnerContext();

    $this->actingAs($user)->postJson(route('weddings.appointments.store', $wedding), ['expected_cycle' => '1',
        'title' => 'Consultation', 'location' => 'Venue', 'appointment_date' => '2027-01-15', 'start_time' => '10:00', 'duration' => 60,
    ])->assertStatus(409);

    expect(Appointment::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
});

test('stale cycle refuses an appointment update and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $appointment = Appointment::factory()->for($wedding)->create(['title' => 'Original']);

    $this->actingAs($user)->patchJson(route('weddings.appointments.update', [$wedding, $appointment]), ['expected_cycle' => '1', 'title' => 'Changed'])
        ->assertStatus(409);

    expect($appointment->fresh()->title)->toBe('Original');
});

test('stale cycle refuses an appointment cancellation and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $appointment = Appointment::factory()->for($wedding)->create(['is_cancelled' => false]);

    $this->actingAs($user)->postJson(route('weddings.appointments.cancel', [$wedding, $appointment]), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect($appointment->fresh()->is_cancelled)->toBeFalse();
});

test('stale cycle refuses an appointment deletion and preserves the row', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $appointment = Appointment::factory()->for($wedding)->create();

    $this->actingAs($user)->deleteJson(route('weddings.appointments.destroy', [$wedding, $appointment]), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect(Appointment::query()->whereKey($appointment->id)->exists())->toBeTrue();
});

test('stale cycle refuses a recurrence group deletion and preserves the group', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $group = RecurrenceGroup::factory()->for($wedding)->create();

    $this->actingAs($user)->deleteJson(route('weddings.recurrence-groups.destroy', [$wedding, $group]), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect(RecurrenceGroup::query()->whereKey($group->id)->exists())->toBeTrue();
});

test('stale cycle refuses an invitation creation and sends nothing', function () {
    Mail::fake();
    [$user, $wedding] = staleCycleOwnerContext();
    $target = User::factory()->create(['email' => 'invited@example.test']);

    $this->actingAs($user)->postJson(route('weddings.invitations.store', $wedding), ['expected_cycle' => '1', 'email' => $target->email])
        ->assertStatus(409);

    expect(WeddingInvitation::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
    Mail::assertNothingSent();
});

test('stale cycle refuses an invitation revocation and preserves the invitation', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $invited = User::factory()->create();
    $invitation = WeddingInvitation::factory()
        ->for($wedding)
        ->for($invited, 'invitedUser')
        ->for($user, 'invitedBy')
        ->create(['code_hash' => hash('sha256', bin2hex(random_bytes(32)))]);

    $this->actingAs($user)->deleteJson(route('weddings.invitations.destroy', [$wedding, $invitation]), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect($invitation->fresh()->revoked_at)->toBeNull();
});

test('stale cycle refuses a membership leave and preserves the membership', function () {
    [$user, $wedding] = staleCycleOwnerContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($member)->deleteJson(route('weddings.membership.destroy', $wedding), ['expected_cycle' => '1'])
        ->assertStatus(409);

    expect(WeddingMember::query()->where('user_id', $member->id)->where('wedding_id', $wedding->id)->exists())->toBeTrue();
});
