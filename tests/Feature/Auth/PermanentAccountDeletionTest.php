<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;

test('eligible deletion removes owned Weddings and only foreign memberships', function () {
    $target = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $collaborator = User::factory()->create();
    $ownedWedding = Wedding::factory()->create();
    $foreignWedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->create(['user_id' => $target->id, 'wedding_id' => $ownedWedding->id]);
    WeddingMember::factory()->create(['user_id' => $target->id, 'wedding_id' => $foreignWedding->id]);
    WeddingMember::factory()->owner()->create(['user_id' => $collaborator->id, 'wedding_id' => $foreignWedding->id]);

    $this->actingAs($target)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password',
        'confirm_permanent_deletion' => true,
    ])->assertRedirect(route('login'));

    $this->assertDatabaseMissing('users', ['id' => $target->id]);
    $this->assertDatabaseMissing('weddings', ['id' => $ownedWedding->id]);
    $this->assertDatabaseHas('weddings', ['id' => $foreignWedding->id]);
    $this->assertDatabaseHas('wedding_members', ['user_id' => $collaborator->id, 'wedding_id' => $foreignWedding->id]);
    $this->assertDatabaseMissing('wedding_members', ['user_id' => $target->id, 'wedding_id' => $foreignWedding->id]);
});

test('permanent deletion removes dependent invitations and preserves unrelated invitations', function (string $dependency) {
    $target = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $collaborator = User::factory()->create();
    $recipient = User::factory()->create();
    $ownedWedding = Wedding::factory()->create();
    $foreignWedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($target, 'user')->for($ownedWedding)->create();
    WeddingMember::factory()->owner()->for($collaborator, 'user')->for($foreignWedding)->create();
    $dependentInvitationId = DB::table('wedding_invitations')->insertGetId([
        'wedding_id' => $dependency === 'owned wedding' ? $ownedWedding->id : $foreignWedding->id,
        'invited_user_id' => $dependency === 'recipient' ? $target->id : $recipient->id,
        'invited_by_user_id' => $dependency === 'inviter' ? $target->id : $collaborator->id,
        'code_hash' => str_repeat('a', 64),
        'expires_at' => now()->addDay(),
    ]);
    $unrelatedInvitationId = DB::table('wedding_invitations')->insertGetId([
        'wedding_id' => $foreignWedding->id,
        'invited_user_id' => $recipient->id,
        'invited_by_user_id' => $collaborator->id,
        'code_hash' => str_repeat('b', 64),
        'expires_at' => now()->addDay(),
    ]);

    $this->actingAs($target)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password',
        'confirm_permanent_deletion' => true,
    ])->assertRedirect(route('login'));

    $this->assertModelMissing($target);
    $this->assertModelMissing($ownedWedding);
    $this->assertModelExists($foreignWedding);
    $this->assertModelExists($collaborator);
    $this->assertModelExists($recipient);
    $this->assertDatabaseMissing('wedding_invitations', ['id' => $dependentInvitationId]);
    $this->assertDatabaseHas('wedding_invitations', ['id' => $unrelatedInvitationId]);
    $this->assertGuest();
})->with(['owned wedding', 'recipient', 'inviter']);

test('an invalid ownership aggregate prevents deletion of the account and its invitations', function () {
    $target = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $otherOwner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($target, 'user')->for($wedding)->create();
    WeddingMember::factory()->owner()->for($otherOwner, 'user')->for($wedding)->create();
    $invitationId = DB::table('wedding_invitations')->insertGetId([
        'wedding_id' => $wedding->id,
        'invited_user_id' => $otherOwner->id,
        'invited_by_user_id' => $target->id,
        'code_hash' => str_repeat('a', 64),
        'expires_at' => now()->addDay(),
    ]);

    $this->actingAs($target)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password',
        'confirm_permanent_deletion' => true,
    ])->assertSessionHasErrors('account');

    $this->assertModelExists($target);
    $this->assertModelExists($wedding);
    $this->assertDatabaseHas('wedding_invitations', ['id' => $invitationId]);
    $this->assertAuthenticatedAs($target);
});
