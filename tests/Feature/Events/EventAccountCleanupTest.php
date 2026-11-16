<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/EventContext.php';

test('account cleanup refuses foreign Event dependencies and rolls back sessions photo jobs and all aggregates', function (bool $automatic, string $reference) {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('e', 40).'.jpg';
    Storage::disk('public')->put($path, 'fixture');
    [$user, $wedding] = eventContext();
    $user->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now('UTC')->subDays(31), 'profile_photo' => $path])->save();
    $event = Event::factory()->for($wedding)->create();
    $foreign = Event::factory()->create();
    $task = null;
    $guestId = null;
    if ($reference === 'task') {
        $task = Task::factory()->for($foreign->wedding)->create(['event_id' => $event->id]);
    } else {
        $guestId = DB::table('guests')->insertGetId(['wedding_id' => $reference === 'inbound_pivot' ? $foreign->wedding_id : $wedding->id, 'name' => 'Fixture Guest', 'created_at' => now('UTC')]);
        DB::table('event_guest')->insert(['event_id' => $reference === 'inbound_pivot' ? $event->id : $foreign->id, 'guest_id' => $guestId]);
    }
    DB::table('sessions')->insert(['id' => 'event-cleanup-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    expect(fn () => $automatic ? app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at')) : app(PermanentlyDeleteAccount::class)->handle($user))->toThrow(ValidationException::class);
    $this->assertModelExists($user);
    $this->assertModelExists($event);
    $this->assertModelExists($foreign);
    $this->assertDatabaseHas('sessions', ['id' => 'event-cleanup-session']);
    $this->assertDatabaseCount('jobs', 0);
    Storage::disk('public')->assertExists($path);
    if ($task !== null) {
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'event_id' => $event->id]);
    }
    if ($guestId !== null) {
        $this->assertDatabaseHas('event_guest', ['guest_id' => $guestId]);
    }
})->with([false, true])->with(['task', 'inbound_pivot', 'outbound_pivot']);

test('account cleanup refuses an owned Task linked to a foreign Event', function (bool $automatic) {
    [$user, $wedding] = eventContext();
    $user->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now('UTC')->subDays(31)])->save();
    $foreignWedding = Wedding::factory()->create();
    $foreignEvent = Event::factory()->for($foreignWedding)->create();
    $ownedTask = Task::factory()->for($wedding)->create(['event_id' => $foreignEvent->id]);

    expect(fn () => $automatic
        ? app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at'))
        : app(PermanentlyDeleteAccount::class)->handle($user)
    )->toThrow(ValidationException::class);
    $this->assertModelExists($user);
    $this->assertModelExists($foreignEvent);
    $this->assertDatabaseHas('tasks', ['id' => $ownedTask->id, 'event_id' => $foreignEvent->id]);
})->with([false, true]);

test('manual and automatic cleanup remove normal and trashed owned Events child first and preserve foreign survivors', function (bool $automatic) {
    [$user, $wedding] = eventContext();
    $user->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now('UTC')->subDays(31)])->save();
    $active = Event::factory()->for($wedding)->create();
    $deleted = Event::factory()->for($wedding)->create();
    $child = RundownItem::factory()->for($deleted)->create();
    $deleted->delete();
    $foreign = Event::factory()->create();
    if ($automatic) {
        app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at'));
    } else {
        app(PermanentlyDeleteAccount::class)->handle($user);
    }
    $this->assertDatabaseMissing('events', ['id' => $active->id]);
    $this->assertDatabaseMissing('events', ['id' => $deleted->id]);
    $this->assertModelMissing($child);
    $this->assertModelExists($foreign);
})->with([false, true]);
