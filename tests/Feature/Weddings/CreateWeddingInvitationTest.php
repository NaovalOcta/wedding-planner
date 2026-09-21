<?php

use App\Mail\WeddingInvitationMail;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Mail;

function weddingInvitationOwner(): array
{
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    return [$owner, $wedding];
}

test('creates an invitation for an eligible registered user and sends its raw token by mail', function () {
    $this->travelTo(now()->startOfSecond());
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $target = User::factory()->create(['email' => 'invited@example.test']);

    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email])
        ->assertRedirect(route('dashboard'));

    $invitation = WeddingInvitation::query()->sole();
    $this->assertDatabaseHas('wedding_invitations', [
        'id' => $invitation->id,
        'wedding_id' => $wedding->id,
        'invited_user_id' => $target->id,
        'invited_by_user_id' => $owner->id,
    ]);
    expect($invitation->expires_at)->toEqual(now()->addMinutes((int) config('wedding-membership.invitation_lifetime_minutes')));

    Mail::assertSent(WeddingInvitationMail::class, function (WeddingInvitationMail $mail) use ($target, $invitation): bool {
        expect($mail->hasTo($target->email))->toBeTrue();
        expect($mail->invitation->is($invitation))->toBeTrue();
        expect($mail->token)->toHaveLength(64);
        expect($mail->token)->toMatch('/^[a-f0-9]+$/');
        expect($mail->token)->not->toBe($invitation->code_hash);
        expect(hash('sha256', $mail->token))->toBe($invitation->code_hash);

        return true;
    });

    $this->travelBack();
});

test('derives audit and lifecycle fields from the server instead of invitation input', function () {
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $target = User::factory()->create(['email' => 'target@example.test']);
    $attacker = User::factory()->create();

    $this->actingAs($owner)->post(route('weddings.invitations.store', $wedding), [
        'email' => $target->email,
        'invited_user_id' => $attacker->id,
        'invited_by_user_id' => $attacker->id,
        'role' => 'owner',
        'accepted_at' => now()->toDateTimeString(),
        'revoked_at' => now()->toDateTimeString(),
    ])->assertRedirect(route('dashboard'));

    $invitation = WeddingInvitation::query()->sole();
    expect($invitation->invited_user_id)->toBe($target->id);
    expect($invitation->invited_by_user_id)->toBe($owner->id);
    expect($invitation->accepted_at)->toBeNull();
    expect($invitation->revoked_at)->toBeNull();
});

test('revokes the prior usable invitation and rejects its token when an owner resends', function () {
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $target = User::factory()->create();

    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email])
        ->assertRedirect(route('dashboard'));
    $firstInvitation = WeddingInvitation::query()->sole();
    $firstToken = null;
    Mail::assertSent(WeddingInvitationMail::class, function (WeddingInvitationMail $mail) use (&$firstToken): bool {
        $firstToken = $mail->token;

        return true;
    });

    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email])
        ->assertRedirect(route('dashboard'));

    $invitations = WeddingInvitation::query()->orderBy('id')->get();
    expect($invitations)->toHaveCount(2);
    expect($firstInvitation->fresh()->revoked_at)->not->toBeNull();
    expect($invitations->last()->code_hash)->not->toBe($firstInvitation->code_hash);

    $this->actingAs($target)
        ->from(route('dashboard'))
        ->post(route('wedding-invitations.redeem'), ['code' => $firstToken])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('code');
});

test('rejects unavailable invitation targets without creating an invitation or sending mail', function () {
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $unverified = User::factory()->unverified()->create(['email' => 'unverified@example.test']);
    $deactivated = User::factory()->deactivatedAt()->create(['email' => 'deactivated@example.test']);

    foreach (['missing@example.test', $unverified->email, $deactivated->email] as $email) {
        $this->actingAs($owner)
            ->from(route('dashboard'))
            ->post(route('weddings.invitations.store', $wedding), ['email' => $email])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('email');
    }

    expect(WeddingInvitation::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('rejects invitations for an existing owner or member', function () {
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    foreach ([$owner->email, $member->email] as $email) {
        $this->actingAs($owner)
            ->from(route('dashboard'))
            ->post(route('weddings.invitations.store', $wedding), ['email' => $email])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('email');
    }

    expect(WeddingInvitation::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('returns 403 when a member or non-member attempts to invite', function () {
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $target = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($member)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email])
        ->assertForbidden();
    $this->actingAs($outsider)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email])
        ->assertForbidden();

    expect(WeddingInvitation::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('redirects guests away from invitation creation', function () {
    $wedding = Wedding::factory()->create();

    $this->post(route('weddings.invitations.store', $wedding), ['email' => 'target@example.test'])
        ->assertRedirect(route('login'));
});

test('throttles only the same owner Wedding and normalized target email combination', function () {
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $target = User::factory()->create(['email' => 'target@example.test']);
    $otherTarget = User::factory()->create(['email' => 'other@example.test']);

    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => ' TARGET@example.test '])
        ->assertRedirect(route('dashboard'));
    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email])
        ->assertRedirect(route('dashboard'));
    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email])
        ->assertTooManyRequests();
    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $otherTarget->email])
        ->assertRedirect(route('dashboard'));

    expect(WeddingInvitation::query()->count())->toBe(3);
    Mail::assertSent(WeddingInvitationMail::class, 3);
});
