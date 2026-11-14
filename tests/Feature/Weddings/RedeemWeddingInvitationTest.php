<?php

use App\Actions\Weddings\RedeemWeddingInvitation;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Validation\ValidationException;

function redeemableInvitation(array $attributes = []): array
{
    $wedding = Wedding::factory()->create();
    $target = User::factory()->create();
    $owner = User::factory()->create();
    $token = bin2hex(random_bytes(32));
    $invitation = WeddingInvitation::factory()
        ->for($wedding)
        ->for($target, 'invitedUser')
        ->for($owner, 'invitedBy')
        ->create(array_merge(['code_hash' => hash('sha256', $token)], $attributes));

    return [$target, $wedding, $invitation, $token];
}

test('creates one member membership and consumes a valid invitation for its eligible target', function () {
    [$target, $wedding, $invitation, $token] = redeemableInvitation();

    $this->actingAs($target)
        ->post(route('wedding-invitations.redeem'), ['code' => $token, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('wedding_members', [
        'user_id' => $target->id,
        'wedding_id' => $wedding->id,
        'role' => 'member',
    ]);
    expect(WeddingMember::query()->where('user_id', $target->id)->where('wedding_id', $wedding->id)->count())->toBe(1);
    expect($invitation->fresh()->accepted_at)->not->toBeNull();
    expect($invitation->fresh()->revoked_at)->toBeNull();
});

test('rejects an invitation token presented by a different authenticated user', function () {
    [$target, $wedding, $invitation, $token] = redeemableInvitation();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->from(route('dashboard'))
        ->post(route('wedding-invitations.redeem'), ['code' => $token, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('code');

    expect(WeddingMember::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
    expect($invitation->fresh()->accepted_at)->toBeNull();
});

test('rejects invalid and unavailable invitation tokens without changing membership state', function () {
    $cases = [
        ['token' => 'not-a-valid-token', 'attributes' => []],
        ['token' => null, 'attributes' => ['expires_at' => now()]],
        ['token' => null, 'attributes' => ['revoked_at' => now()]],
        ['token' => null, 'attributes' => ['accepted_at' => now()]],
    ];

    foreach ($cases as $case) {
        [$target, $wedding, $invitation, $validToken] = redeemableInvitation($case['attributes']);

        $this->actingAs($target)
            ->from(route('dashboard'))
            ->post(route('wedding-invitations.redeem'), ['code' => $case['token'] ?? $validToken, 'expected_cycle' => '1'])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('code');

        expect(WeddingMember::query()->where('user_id', $target->id)->where('wedding_id', $wedding->id)->count())->toBe(0);
        expect($invitation->fresh()->accepted_at?->toDateTimeString())
            ->toBe(($case['attributes']['accepted_at'] ?? null)?->toDateTimeString());
    }
});

test('rejects a currently ineligible invitation target and preserves the invitation', function () {
    [$target, $wedding, $invitation, $token] = redeemableInvitation();
    $target->forceFill(['email_verified_at' => null])->save();

    $this->actingAs($target)
        ->from(route('dashboard'))
        ->post(route('wedding-invitations.redeem'), ['code' => $token, 'expected_cycle' => '1'])
        ->assertRedirect(route('verification.notice'));

    expect(WeddingMember::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
    expect($invitation->fresh()->accepted_at)->toBeNull();
});

test('rechecks invitation eligibility inside redemption after the invitation route boundary', function () {
    [$target, $wedding, $invitation, $token] = redeemableInvitation();
    $target->forceFill(['email_verified_at' => null])->save();

    expect(fn () => app(RedeemWeddingInvitation::class)->handle($target, $token, '1'))
        ->toThrow(ValidationException::class);

    expect(WeddingMember::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
    expect($invitation->fresh()->accepted_at)->toBeNull();
});

test('rejects an existing membership and replayed invitation redemption', function () {
    [$target, $wedding, $invitation, $token] = redeemableInvitation();
    WeddingMember::factory()->for($target)->for($wedding)->create();

    $this->actingAs($target)
        ->from(route('dashboard'))
        ->post(route('wedding-invitations.redeem'), ['code' => $token, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('code');

    expect($invitation->fresh()->accepted_at)->toBeNull();
});

test('redirects guests away from invitation redemption', function () {
    $this->post(route('wedding-invitations.redeem'), ['code' => 'token', 'expected_cycle' => '1'])
        ->assertRedirect(route('login.owner'));
});
