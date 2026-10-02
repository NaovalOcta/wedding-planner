<?php

use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;

test('eligible deletion removes owned Weddings and only foreign memberships', function () {
    $target = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $collaborator = User::factory()->create();
    $ownedWedding = Wedding::factory()->create();
    $foreignWedding = Wedding::factory()->create();
    $unrelatedWedding = Wedding::factory()->create();
    $unrelatedOwner = User::factory()->create();
    WeddingMember::factory()->owner()->create(['user_id' => $target->id, 'wedding_id' => $ownedWedding->id]);
    WeddingMember::factory()->create(['user_id' => $target->id, 'wedding_id' => $foreignWedding->id]);
    WeddingMember::factory()->owner()->create(['user_id' => $collaborator->id, 'wedding_id' => $foreignWedding->id]);
    WeddingMember::factory()->owner()->create(['user_id' => $unrelatedOwner->id, 'wedding_id' => $unrelatedWedding->id]);
    WeddingInvitation::factory()
        ->for($foreignWedding)
        ->for($target, 'invitedUser')
        ->for($collaborator, 'invitedBy')
        ->create();
    WeddingInvitation::factory()
        ->for($ownedWedding)
        ->for($collaborator, 'invitedUser')
        ->for($target, 'invitedBy')
        ->create();
    $unrelatedInvitation = WeddingInvitation::factory()
        ->for($unrelatedWedding)
        ->for($unrelatedOwner, 'invitedUser')
        ->for($collaborator, 'invitedBy')
        ->create();

    $ownedChecklist = Checklist::factory()->for($ownedWedding)->create();
    $ownedGroupedTask = Task::factory()->grouped($ownedChecklist)->create();
    $ownedStandaloneTask = Task::factory()->for($ownedWedding)->create();
    $foreignChecklist = Checklist::factory()->for($foreignWedding)->create();
    $foreignTask = Task::factory()->grouped($foreignChecklist)->create();

    $this->actingAs($target)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password',
        'confirm_permanent_deletion' => true,
    ])->assertRedirect(route('login'));

    $this->assertDatabaseMissing('users', ['id' => $target->id]);
    $this->assertDatabaseMissing('weddings', ['id' => $ownedWedding->id]);
    $this->assertDatabaseHas('weddings', ['id' => $foreignWedding->id]);
    $this->assertDatabaseHas('wedding_members', ['user_id' => $collaborator->id, 'wedding_id' => $foreignWedding->id]);
    $this->assertDatabaseMissing('wedding_members', ['user_id' => $target->id, 'wedding_id' => $foreignWedding->id]);
    $this->assertModelExists($unrelatedInvitation);
    $this->assertModelMissing($ownedChecklist);
    $this->assertModelMissing($ownedGroupedTask);
    $this->assertModelMissing($ownedStandaloneTask);
    $this->assertModelExists($foreignChecklist);
    $this->assertModelExists($foreignTask);
    expect(WeddingInvitation::query()->count())->toBe(1);
});
