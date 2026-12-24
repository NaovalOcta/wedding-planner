<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

test('a deletion confirmation cannot survive a credential change before its locked cleanup', function () {
    $target = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($target, 'user')->for($wedding)->create();
    User::query()->whereKey($target->id)->update(['password' => Hash::make('changed-password')]);

    expect(fn () => app(PermanentlyDeleteAccount::class)->handle($target))->toThrow(ValidationException::class);

    $this->assertModelExists($target);
    $this->assertModelExists($wedding);
    $this->assertDatabaseHas('wedding_members', ['user_id' => $target->id, 'wedding_id' => $wedding->id]);
    $this->assertDatabaseCount('jobs', 0);
});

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

test('a failed account deletion rolls back dependent cleanup and keeps the current session', function (bool $cancelDeletion) {
    $this->freezeTime();
    Exceptions::fake();
    $target = User::factory()->googleOnly()->deactivatedAt(now()->subDays(31))->create();
    $otherUser = User::factory()->create();
    $ownedWedding = Wedding::factory()->create();
    $foreignWedding = Wedding::factory()->create();
    $ownedMembership = WeddingMember::factory()->owner()->for($target, 'user')->for($ownedWedding)->create();
    $foreignMembership = WeddingMember::factory()->for($target, 'user')->for($foreignWedding)->create();
    $foreignOwner = WeddingMember::factory()->owner()->for($otherUser, 'user')->for($foreignWedding)->create();
    $identity = $target->authenticationIdentities()->firstOrFail();
    $invitationId = DB::table('wedding_invitations')->insertGetId([
        'wedding_id' => $ownedWedding->id,
        'invited_user_id' => $otherUser->id,
        'invited_by_user_id' => $target->id,
        'code_hash' => str_repeat('c', 64),
        'expires_at' => now()->addDay(),
    ]);
    DB::table('password_reset_tokens')->insert([
        'email' => $target->email,
        'token' => 'test-only-token-hash',
        'created_at' => now(),
    ]);
    DB::table('sessions')->insert([
        'id' => 'other-device-session',
        'user_id' => $target->id,
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);
    User::deleting(static function () use ($cancelDeletion): false {
        if ($cancelDeletion) {
            return false;
        }

        throw new RuntimeException('Account deletion failed.');
    });

    $response = $this->actingAs($target)
        ->withSession(['google_sensitive_confirmation_user_id' => $target->id])
        ->delete(route('account.permanent-deletion.destroy'), ['confirm_permanent_deletion' => true]);

    $this->assertModelExists($target);
    $this->assertModelExists($ownedWedding);
    $this->assertModelExists($foreignWedding);
    $this->assertModelExists($ownedMembership);
    $this->assertModelExists($foreignMembership);
    $this->assertModelExists($foreignOwner);
    $this->assertModelExists($identity);
    $this->assertDatabaseHas('wedding_invitations', ['id' => $invitationId]);
    $this->assertDatabaseHas('password_reset_tokens', ['email' => $target->email]);
    $this->assertDatabaseHas('sessions', ['id' => 'other-device-session', 'user_id' => $target->id]);
    $response->assertServerError();
    $this->assertAuthenticatedAs($target);
    Exceptions::assertReported(RuntimeException::class);
})->with(['cancelled by model event' => [true], 'exception during deletion' => [false]]);

test('member account deletion without owned Weddings preserves unrelated invitations on the same Wedding', function () {
    $this->freezeTime();
    $target = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $owner = User::factory()->create();
    $recipient = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $ownerMembership = WeddingMember::factory()->owner()->for($owner, 'user')->for($wedding)->create();
    WeddingMember::factory()->for($target, 'user')->for($wedding)->create();
    $relatedId = DB::table('wedding_invitations')->insertGetId([
        'wedding_id' => $wedding->id,
        'invited_user_id' => $target->id,
        'invited_by_user_id' => $owner->id,
        'code_hash' => str_repeat('d', 64),
        'expires_at' => now()->addDay(),
    ]);
    $unrelatedId = DB::table('wedding_invitations')->insertGetId([
        'wedding_id' => $wedding->id,
        'invited_user_id' => $recipient->id,
        'invited_by_user_id' => $owner->id,
        'code_hash' => str_repeat('e', 64),
        'expires_at' => now()->addDay(),
    ]);

    $this->actingAs($target)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password',
        'confirm_permanent_deletion' => true,
    ])->assertRedirect(route('login'));

    $this->assertModelMissing($target);
    $this->assertModelExists($wedding);
    $this->assertModelExists($ownerMembership);
    $this->assertModelExists($recipient);
    $this->assertDatabaseMissing('wedding_invitations', ['id' => $relatedId]);
    $this->assertDatabaseHas('wedding_invitations', ['id' => $unrelatedId]);
    $this->assertGuest();
});
