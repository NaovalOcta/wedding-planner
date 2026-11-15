<?php

use App\Actions\Weddings\ResetWedding;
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
    expect($target->hasVerifiedEmail())->toBeTrue();
    $userCount = User::query()->count();
    $passwordHash = $target->getRawOriginal('password');
    $targetBefore = $target->fresh()->getAttributes();
    $ownership = $owner->weddingMemberships()->sole()->getAttributes();

    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));

    $invitation = WeddingInvitation::query()->sole();
    $this->assertDatabaseHas('wedding_invitations', [
        'id' => $invitation->id,
        'wedding_id' => $wedding->id,
        'invited_user_id' => $target->id,
        'invited_by_user_id' => $owner->id,
    ]);
    expect($invitation->expires_at)->toEqual(now()->addMinutes((int) config('wedding-membership.invitation_lifetime_minutes')));
    $this->assertDatabaseCount('users', $userCount);
    $this->assertDatabaseCount('wedding_members', 1);
    $this->assertDatabaseMissing('wedding_members', ['user_id' => $target->id]);
    expect($target->fresh()->getRawOriginal('password'))->toBe($passwordHash);
    expect($target->fresh()->getAttributes())->toBe($targetBefore);
    expect($owner->weddingMemberships()->sole()->getAttributes())->toBe($ownership);

    Mail::assertSent(WeddingInvitationMail::class, function (WeddingInvitationMail $mail) use ($target, $invitation): bool {
        expect($mail->hasTo($target->email))->toBeTrue();
        expect($mail->invitation->is($invitation))->toBeTrue();
        expect($mail->token)->toHaveLength(64);
        expect($mail->token)->toMatch('/^[a-f0-9]+$/');
        expect($mail->token)->not->toBe($invitation->code_hash);
        expect(hash('sha256', $mail->token))->toBe($invitation->code_hash);

        return true;
    });
    Mail::assertSent(WeddingInvitationMail::class, 1);

    $this->travelBack();
});

test('after a reset and re-onboarding a newly issued invitation can be redeemed while the pre-reset token stays invalid', function () {
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $first = User::factory()->create(['email' => 'first@example.test']);
    $second = User::factory()->create(['email' => 'second@example.test']);

    // A pre-reset invitation exists for the first invitee.
    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $first->email, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));
    $oldInvitation = WeddingInvitation::query()->sole();
    $oldToken = null;
    Mail::assertSent(WeddingInvitationMail::class, function (WeddingInvitationMail $mail) use (&$oldToken): bool {
        $oldToken = $mail->token;

        return true;
    });

    // Reset, then complete same-root re-onboarding as the owner (cycle 2).
    app(ResetWedding::class)->handle($owner, $wedding, '1');
    $this->actingAs($owner)
        ->post(route('weddings.onboarding.complete', $wedding), [
            'wedding_name' => 'Reset Wedding',
            'bride_name' => 'Bride',
            'groom_name' => 'Groom',
            'wedding_date' => '2027-03-01',
            'wedding_end_date' => '2027-03-01',
            'description' => null,
            'venue' => 'Venue',
            'address' => 'Address',
            'city' => 'Jakarta',
            'initial_guest_count' => 100,
            'expected_cycle' => '2',
        ])
        ->assertRedirect();

    // The pre-reset token cannot be redeemed during or after the new cycle.
    $this->actingAs($first)
        ->from(route('dashboard'))
        ->post(route('wedding-invitations.redeem'), ['code' => $oldToken, 'expected_cycle' => '2'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('code');
    $this->assertDatabaseMissing('wedding_members', ['user_id' => $first->id]);

    // The owner issues a fresh invitation in the new cycle; it works normally.
    Mail::fake();
    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $second->email, 'expected_cycle' => '2'])
        ->assertRedirect(route('dashboard'));
    $newInvitation = WeddingInvitation::query()->whereNull('revoked_at')->whereNull('accepted_at')->latest('id')->firstOrFail();
    $newToken = null;
    Mail::assertSent(WeddingInvitationMail::class, function (WeddingInvitationMail $mail) use (&$newToken): bool {
        $newToken = $mail->token;

        return true;
    });

    expect($newInvitation->id)->not->toBe($oldInvitation->id);

    $this->actingAs($second)
        ->post(route('wedding-invitations.redeem'), ['code' => $newToken, 'expected_cycle' => '2'])
        ->assertRedirect(route('dashboard'));
    $this->assertDatabaseHas('wedding_members', [
        'user_id' => $second->id,
        'wedding_id' => $wedding->id,
        'role' => 'member',
    ]);

    // The pre-reset token is still rejected afterwards.
    $this->actingAs($first)
        ->from(route('dashboard'))
        ->post(route('wedding-invitations.redeem'), ['code' => $oldToken, 'expected_cycle' => '2'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('code');
    $this->assertDatabaseMissing('wedding_members', ['user_id' => $first->id]);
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
        'expected_cycle' => '1',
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
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));
    $firstInvitation = WeddingInvitation::query()->sole();
    $firstToken = null;
    Mail::assertSent(WeddingInvitationMail::class, function (WeddingInvitationMail $mail) use (&$firstToken): bool {
        $firstToken = $mail->token;

        return true;
    });

    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));

    $invitations = WeddingInvitation::query()->orderBy('id')->get();
    expect($invitations)->toHaveCount(2);
    expect($firstInvitation->fresh()->revoked_at)->not->toBeNull();
    expect($invitations->last()->code_hash)->not->toBe($firstInvitation->code_hash);

    $this->actingAs($target)
        ->from(route('dashboard'))
        ->post(route('wedding-invitations.redeem'), ['code' => $firstToken, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('code');
});

test('rejects unavailable invitation targets without creating an invitation or sending mail', function () {
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $unverified = User::factory()->unverified()->create(['email' => 'unverified@example.test']);
    $deactivated = User::factory()->deactivatedAt()->create(['email' => 'deactivated@example.test']);
    $userCount = User::query()->count();
    $usersBefore = User::query()->orderBy('id')->get()->map(fn (User $user): array => $user->getAttributes())->all();
    $ownership = $owner->weddingMemberships()->sole()->getAttributes();

    foreach (['missing@example.test', $unverified->email, $deactivated->email] as $email) {
        $target = User::query()->where('email', $email)->first();
        $targetBefore = $target?->getAttributes();
        $this->actingAs($owner)
            ->from(route('dashboard'))
            ->post(route('weddings.invitations.store', $wedding), ['email' => $email, 'expected_cycle' => '1'])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('wedding_invitations', 0);
        $this->assertDatabaseCount('users', $userCount);
        $this->assertDatabaseCount('wedding_members', 1);
        expect(User::query()->orderBy('id')->get()->map(fn (User $user): array => $user->getAttributes())->all())->toBe($usersBefore);
        expect($owner->weddingMemberships()->sole()->getAttributes())->toBe($ownership);
        if ($target === null) {
            $this->assertDatabaseMissing('users', ['email' => $email]);
        } else {
            $this->assertDatabaseHas('users', [
                'id' => $target->id,
                'email' => $email,
                'password' => $targetBefore['password'],
                'email_verified_at' => $targetBefore['email_verified_at'],
                'account_status' => $targetBefore['account_status'],
            ]);
            $this->assertDatabaseMissing('wedding_members', ['user_id' => $target->id]);
            $this->assertDatabaseMissing('wedding_invitations', ['invited_user_id' => $target->id]);
            expect($target->fresh()->getAttributes())->toBe($targetBefore);
        }
        Mail::assertNothingSent();
    }

    expect(WeddingInvitation::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('rejects a resend after the target loses verification without changing the existing invitation or relationships', function () {
    $this->freezeTime();
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $target = User::factory()->create();
    $userCount = User::query()->count();
    $passwordHash = $target->getRawOriginal('password');
    $ownership = $owner->weddingMemberships()->sole()->getAttributes();
    expect($target->hasVerifiedEmail())->toBeTrue();
    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
    $invitation = WeddingInvitation::query()->sole();
    expect($invitation->isUsable())->toBeTrue();
    Mail::assertSent(WeddingInvitationMail::class, 1);
    $invitationBefore = $invitation->getAttributes();
    $target->forceFill(['email_verified_at' => null])->save();
    $targetBefore = $target->fresh()->getAttributes();
    expect($target->fresh()->hasVerifiedEmail())->toBeFalse();
    Mail::fake();

    $this->actingAs($owner)->from(route('dashboard'))
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'))->assertSessionHasErrors('email');

    $this->assertDatabaseCount('wedding_invitations', 1);
    $this->assertDatabaseHas('wedding_invitations', [
        'id' => $invitation->id,
        'wedding_id' => $wedding->id,
        'invited_user_id' => $target->id,
        'code_hash' => $invitationBefore['code_hash'],
        'expires_at' => $invitationBefore['expires_at'],
        'accepted_at' => $invitationBefore['accepted_at'],
        'revoked_at' => $invitationBefore['revoked_at'],
    ]);
    expect($invitation->fresh()->getAttributes())->toBe($invitationBefore);
    $this->assertDatabaseCount('users', $userCount);
    $this->assertDatabaseCount('wedding_members', 1);
    $this->assertDatabaseMissing('wedding_members', ['user_id' => $target->id]);
    expect($target->fresh()->getRawOriginal('password'))->toBe($passwordHash);
    expect($target->fresh()->getAttributes())->toBe($targetBefore);
    expect($owner->weddingMemberships()->sole()->getAttributes())->toBe($ownership);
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
            ->post(route('weddings.invitations.store', $wedding), ['email' => $email, 'expected_cycle' => '1'])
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
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email, 'expected_cycle' => '1'])
        ->assertForbidden();
    $this->actingAs($outsider)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email, 'expected_cycle' => '1'])
        ->assertForbidden();

    expect(WeddingInvitation::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('redirects guests away from invitation creation', function () {
    $wedding = Wedding::factory()->create();

    $this->post(route('weddings.invitations.store', $wedding), ['email' => 'target@example.test', 'expected_cycle' => '1'])
        ->assertRedirect(route('login.owner'));
});

test('throttles only the same owner Wedding and normalized target email combination', function () {
    Mail::fake();
    [$owner, $wedding] = weddingInvitationOwner();
    $target = User::factory()->create(['email' => 'target@example.test']);
    $otherTarget = User::factory()->create(['email' => 'other@example.test']);

    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => ' TARGET@example.test ', 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));
    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));
    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $target->email, 'expected_cycle' => '1'])
        ->assertTooManyRequests();
    $this->actingAs($owner)
        ->post(route('weddings.invitations.store', $wedding), ['email' => $otherTarget->email, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));

    expect(WeddingInvitation::query()->count())->toBe(3);
    Mail::assertSent(WeddingInvitationMail::class, 3);
});
