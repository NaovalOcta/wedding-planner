<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

test('manual and automatic shared account cleanup delete owned groups and preserve foreign groups', function (bool $automatic) {
    $user = User::factory()->deactivatedAt(now('UTC')->subDays(31))->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $child = Appointment::factory()->inGroup($group, 1)->create();
    $foreign = RecurrenceGroup::factory()->create();
    $foreignChild = Appointment::factory()->inGroup($foreign, 1)->create();
    if ($automatic) {
        app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at'));
    } else {
        app(PermanentlyDeleteAccount::class)->handle($user);
    }
    $this->assertModelMissing($user);
    $this->assertModelMissing($child);
    $this->assertModelMissing($group);
    $this->assertDatabaseMissing('weddings', ['id' => $wedding->id]);
    $this->assertModelExists($foreign);
    $this->assertModelExists($foreignChild);
})->with([false, true]);

test('group corruption and deletion failures roll back account dependencies sessions and durable photo cleanup', function (bool $automatic, string $scenario) {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'fixture');
    $user = User::factory()->deactivatedAt(now('UTC')->subDays(31))->create(['profile_photo' => $path]);
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $foreignWedding = Wedding::factory()->create();
    $group = RecurrenceGroup::factory()->for($scenario === 'outbound' ? $foreignWedding : $wedding)->create();
    $child = Appointment::factory()->inGroup($group, 1)->create(['wedding_id' => $scenario === 'inbound' ? $foreignWedding->id : $wedding->id, 'recurrence_sequence' => $scenario === 'null-sequence' ? null : 1]);
    DB::table('sessions')->insert(['id' => 'appointment-cleanup-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    if ($scenario === 'failure') {
        Event::listen(QueryExecuted::class, function (QueryExecuted $event) {
            if (str_starts_with(strtolower($event->sql), 'delete from `recurrence_groups`')) {
                throw new RuntimeException('Injected failure');
            }
        });
    }
    try {
        expect(fn () => $automatic ? app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at')) : app(PermanentlyDeleteAccount::class)->handle($user))->toThrow($scenario === 'failure' ? RuntimeException::class : ValidationException::class);
    } finally {
        Event::forget(QueryExecuted::class);
    }
    $this->assertModelExists($user);
    $this->assertModelExists($child);
    $this->assertModelExists($group);
    $this->assertDatabaseHas('sessions', ['id' => 'appointment-cleanup-session']);
    $this->assertDatabaseCount('jobs', 0);
    Storage::disk('public')->assertExists($path);
})->with([false, true])->with(['inbound', 'outbound', 'null-sequence', 'failure']);

test('owned soft deleted Wedding groups are removed by shared cleanup', function () {
    $user = User::factory()->deactivatedAt(now('UTC')->subDays(31))->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $child = Appointment::factory()->inGroup($group, 1)->create();
    $wedding->delete();
    app(PermanentlyDeleteAccount::class)->handle($user);
    $this->assertModelMissing($group);
    $this->assertModelMissing($child);
    $this->assertDatabaseMissing('weddings', ['id' => $wedding->id]);
});

test('changed owned Wedding set refuses account deletion before any destructive cleanup', function () {
    $user = User::factory()->deactivatedAt(now('UTC')->subDays(31))->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $membershipChanged = false;
    Event::listen(QueryExecuted::class, function (QueryExecuted $event) use (&$membershipChanged, $user) {
        if (! $membershipChanged && str_starts_with(strtolower($event->sql), 'select `wedding_id` from `wedding_members`')) {
            $membershipChanged = true;
            DB::table('wedding_members')->where('user_id', $user->id)->update(['role' => 'member']);
        }
    });
    try {
        expect(fn () => app(PermanentlyDeleteAccount::class)->handle($user))->toThrow(ValidationException::class);
    } finally {
        Event::forget(QueryExecuted::class);
    }
    $this->assertModelExists($user);
    $this->assertDatabaseHas('wedding_members', ['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);
});
