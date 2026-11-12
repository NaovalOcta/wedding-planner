<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

function guestCleanupEvent(Wedding $wedding): int
{
    return DB::table('events')->insertGetId(['wedding_id' => $wedding->id, 'title' => 'Reception', 'start_at' => '2027-06-12 10:00:00', 'end_at' => '2027-06-12 12:00:00', 'location' => 'Venue', 'status' => 'upcoming']);
}

test('shared account deletion removes current Guest dependencies child first and preserves foreign aggregates', function (string $mode): void {
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $owned = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($account, 'user')->for($owned)->create();
    $guest = Guest::factory()->removed()->for($owned)->create();
    $rsvp = Rsvp::factory()->for($guest)->create();
    $challenge = PhoneVerificationChallenge::factory()->for($owned)->create();
    $delivery = GuestMessageDelivery::factory()->for($guest)->create();
    $eventId = guestCleanupEvent($owned);
    DB::table('event_guest')->insert(['event_id' => $eventId, 'guest_id' => $guest->id]);
    $foreignGuest = Guest::factory()->removed()->create();
    $foreignRsvp = Rsvp::factory()->for($foreignGuest)->create();
    $foreignChallenge = PhoneVerificationChallenge::factory()->for($foreignGuest->wedding)->create();
    $foreignDelivery = GuestMessageDelivery::factory()->for($foreignGuest)->create();
    $foreignEventId = guestCleanupEvent($foreignGuest->wedding);
    DB::table('event_guest')->insert(['event_id' => $foreignEventId, 'guest_id' => $foreignGuest->id]);
    $collaborator = User::factory()->create();
    WeddingMember::factory()->for($collaborator, 'user')->for($owned)->create();

    if ($mode === 'automatic') {
        $this->artisan('accounts:delete-expired')->assertSuccessful();
    } else {
        $this->actingAs($account)->delete(route('account.permanent-deletion.destroy'), ['password' => 'password', 'confirm_permanent_deletion' => true])->assertSessionHasNoErrors();
    }

    foreach ([$account, $guest, $rsvp, $challenge, $delivery] as $model) {
        $this->assertModelMissing($model);
    }
    $this->assertDatabaseMissing('weddings', ['id' => $owned->id]);
    $this->assertDatabaseMissing('events', ['id' => $eventId]);
    $this->assertDatabaseMissing('event_guest', ['guest_id' => $guest->id]);
    foreach ([$foreignGuest, $foreignRsvp, $foreignChallenge, $foreignDelivery, $collaborator] as $model) {
        $this->assertModelExists($model);
    }
    $this->assertDatabaseHas('event_guest', ['event_id' => $foreignEventId, 'guest_id' => $foreignGuest->id]);
})->with(['manual', 'automatic']);

test('both directions of cross-Wedding Event Guest anomalies refuse deletion and roll back photo and session effects', function (string $direction, string $mode): void {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('c', 40).'.jpg';
    Storage::disk('public')->put($path, 'profile');
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);
    $owned = Wedding::factory()->create();
    $foreign = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($account, 'user')->for($owned)->create();
    $guest = Guest::factory()->for($direction === 'owned Event' ? $foreign : $owned)->create();
    $eventId = guestCleanupEvent($direction === 'owned Event' ? $owned : $foreign);
    DB::table('event_guest')->insert(['event_id' => $eventId, 'guest_id' => $guest->id]);
    $challenge = PhoneVerificationChallenge::factory()->for($owned)->create();
    $delivery = GuestMessageDelivery::factory()->for($guest)->create();
    DB::table('sessions')->insert(['id' => 'guest-cleanup-session', 'user_id' => $account->id, 'payload' => '', 'last_activity' => time()]);

    $action = app(PermanentlyDeleteAccount::class);
    expect(fn () => $mode === 'automatic' ? $action->handleAutomatically($account->id, $account->getRawOriginal('deactivated_at')) : $action->handle($account))
        ->toThrow(ValidationException::class, 'Event–Guest ownership integrity');

    foreach ([$account, $owned, $foreign, $guest, $challenge, $delivery] as $model) {
        $this->assertModelExists($model);
    }
    $this->assertDatabaseHas('event_guest', ['event_id' => $eventId, 'guest_id' => $guest->id]);
    $this->assertDatabaseHas('sessions', ['id' => 'guest-cleanup-session']);
    $this->assertDatabaseCount('jobs', 0);
    Storage::disk('public')->assertExists($path);
})->with(['owned Event', 'owned Guest'])->with(['manual', 'automatic']);

test('late deletion failure restores Guest proof delivery response and session dependencies', function (): void {
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($account, 'user')->for($wedding)->create();
    $guest = Guest::factory()->removed()->for($wedding)->create();
    $rsvp = Rsvp::factory()->for($guest)->create();
    $challenge = PhoneVerificationChallenge::factory()->for($wedding)->create();
    $delivery = GuestMessageDelivery::factory()->for($guest)->create();
    DB::table('sessions')->insert(['id' => 'rollback-guest-session', 'user_id' => $account->id, 'payload' => '', 'last_activity' => time()]);
    User::deleting(static fn (): false => false);

    expect(fn () => app(PermanentlyDeleteAccount::class)->handle($account))->toThrow(RuntimeException::class, 'Account could not be permanently deleted');

    foreach ([$account, $wedding, $guest, $rsvp, $challenge, $delivery] as $model) {
        $this->assertModelExists($model);
    }
    $this->assertDatabaseHas('sessions', ['id' => 'rollback-guest-session']);
});

test('reconfirmation challenge dependencies delete child first and cross Wedding authority fails closed', function (string $direction): void {
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $owned = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($account, 'user')->for($owned)->create();
    $foreign = Wedding::factory()->create();
    $guest = Guest::factory()->verified()->for($direction === 'owned challenge' ? $foreign : $owned)->create();
    $challenge = PhoneVerificationChallenge::factory()->for($direction === 'owned guest' ? $foreign : $owned)->create(['purpose' => 'reconfirm', 'reconfirmation_guest_id' => $guest->id, 'reconfirmation_generation' => 1]);
    if ($direction === 'same wedding') {
        app(PermanentlyDeleteAccount::class)->handle($account);
        $this->assertModelMissing($challenge);
        $this->assertModelMissing($guest);
    } else {
        expect(fn () => app(PermanentlyDeleteAccount::class)->handle($account))->toThrow(ValidationException::class, 'Reconfirmation ownership integrity');
        foreach ([$account, $owned, $foreign, $guest, $challenge] as $model) {
            $this->assertModelExists($model);
        }
    }
})->with(['same wedding', 'owned guest', 'owned challenge']);
