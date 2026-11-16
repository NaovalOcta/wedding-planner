<?php

use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('supports recoverable versioned events and unscheduled rundown without changing existing foreign keys', function () {
    expect(Schema::hasColumns('events', ['deleted_at', 'lock_version']))->toBeTrue();
    $wedding = Wedding::factory()->create();
    $eventId = DB::table('events')->insertGetId(['wedding_id' => $wedding->id, 'title' => 'Draft', 'status' => 'Draft']);
    DB::table('rundown_items')->insert(['event_id' => $eventId, 'activity_name' => 'Preparation']);

    expect(DB::table('events')->find($eventId)->lock_version)->toBe(0);
    $this->assertDatabaseHas('rundown_items', ['event_id' => $eventId, 'start_at' => null, 'end_at' => null]);
});

test('forward alignment preserves existing UTC values and refuses partial schema or unsafe rollback', function () {
    $migration = require database_path('migrations/2026_10_24_065635_align_event_and_rundown_management_schema.php');
    DB::rollBack();
    expect(DB::table('events')->count())->toBe(0);
    $wedding = Wedding::factory()->create();
    $id = null;
    try {
        $migration->down();
        $id = DB::table('events')->insertGetId(['wedding_id' => $wedding->id, 'title' => 'Original UTC', 'status' => 'Draft', 'start_at' => '2027-01-15 16:59:59', 'end_at' => '2027-01-16 00:00:01']);
        $child = DB::table('rundown_items')->insertGetId(['event_id' => $id, 'activity_name' => 'Original', 'start_at' => '2027-01-15 17:00:00', 'end_at' => '2027-01-15 18:00:00']);
        $migration->up();
        $this->assertDatabaseHas('events', ['id' => $id, 'start_at' => '2027-01-15 16:59:59', 'end_at' => '2027-01-16 00:00:01', 'lock_version' => 0]);
        $this->assertDatabaseHas('rundown_items', ['id' => $child, 'start_at' => '2027-01-15 17:00:00']);
        expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'partial Event schema');
        DB::table('rundown_items')->where('id', $child)->update(['start_at' => null, 'end_at' => null]);
        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Rollback would discard');
        expect(Schema::hasColumns('events', ['deleted_at', 'lock_version']))->toBeTrue();
    } finally {
        if ($id !== null) {
            DB::table('rundown_items')->where('event_id', $id)->delete();
            DB::table('events')->where('id', $id)->delete();
        }
        if (! Schema::hasColumn('events', 'deleted_at')) {
            $migration->up();
        }
        $wedding->forceDelete();
        DB::beginTransaction();
    }
});
