<?php

use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('forward conversion requires explicit provenance preserves every source value and refuses ambiguity atomically', function () {
    $prepare = require database_path('migrations/2026_10_18_103806_prepare_appointment_schedule_fields.php');
    $backfill = require database_path('migrations/2026_10_18_103807_backfill_appointment_schedule_fields.php');
    $finalize = require database_path('migrations/2026_10_18_103808_finalize_appointment_schedule_fields.php');
    DB::rollBack();
    expect(DB::table('appointments')->count())->toBe(0);
    $wedding = Wedding::factory()->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $ids = [];
    try {
        $finalize->down();
        $prepare->down();
        foreach (['upcoming', 'ongoing', 'completed', 'cancelled'] as $index => $status) {
            $id = DB::table('appointments')->insertGetId(['wedding_id' => $wedding->id, 'wedding_vendor_id' => $vendor->id,
                'title' => 'Preserved '.$status, 'description' => 'Original description', 'location' => 'Original location',
                'start_at' => '2027-01-'.(15 + $index).' 23:30:31', 'duration' => 60, 'status' => $status,
                'recurrence_enabled' => false, 'reminder_enabled' => false, 'created_at' => '2026-01-01 01:02:03', 'updated_at' => '2026-01-02 04:05:06']);
            $ids[] = $id;
            $backfill->legacyMappings[$id] = ['source_timezone' => 'UTC', 'source_status' => $status, 'is_cancelled' => $status === 'cancelled'];
        }
        $prepare->up();
        expect(fn () => $prepare->up())->toThrow(LogicException::class);
        $unmapped = require database_path('migrations/2026_10_18_103807_backfill_appointment_schedule_fields.php');
        expect(fn () => $unmapped->up())->toThrow(LogicException::class, 'explicit validated mapping');
        foreach ([['status' => 'unknown'], ['recurrence_enabled' => true], ['reminder_enabled' => true], ['duration' => 0], ['duration' => 1441], ['recurrence_interval' => 1], ['reminder_offset' => 0]] as $invalid) {
            $source = (array) DB::table('appointments')->find($ids[3]);
            DB::table('appointments')->where('id', $ids[3])->update($invalid);
            expect(fn () => $backfill->up())->toThrow(LogicException::class);
            expect(DB::table('appointments')->whereNotNull('appointment_date')->count())->toBe(0);
            DB::table('appointments')->where('id', $ids[3])->update($source);
        }
        $approvedMapping = $backfill->legacyMappings[$ids[0]];
        foreach ([[], ['source_timezone' => 'Unknown'], [...$approvedMapping, 'is_cancelled' => 'false']] as $malformed) {
            $backfill->legacyMappings[$ids[0]] = $malformed;
            expect(fn () => $backfill->up())->toThrow(LogicException::class);
            expect(DB::table('appointments')->whereNotNull('appointment_date')->count())->toBe(0);
        }
        $backfill->legacyMappings[$ids[0]] = $approvedMapping;
        $originalStart = DB::table('appointments')->where('id', $ids[2])->value('start_at');
        DB::table('appointments')->where('id', $ids[2])->update(['start_at' => '2027-01-15 23:30:31']);
        expect(fn () => $backfill->up())->toThrow(LogicException::class, 'overlap');
        expect(DB::table('appointments')->whereNotNull('appointment_date')->count())->toBe(0);
        DB::table('appointments')->where('id', $ids[2])->update(['start_at' => $originalStart]);
        $backfill->up();
        DB::table('appointments')->where('id', $ids[2])->update(['start_time' => '07:00:00']);
        expect(fn () => $backfill->up())->toThrow(LogicException::class, 'differs');
        DB::table('appointments')->where('id', $ids[2])->update(['start_time' => '06:30:31']);
        $backfill->up();
        $finalize->legacyMappings = $backfill->legacyMappings;
        $finalize->up();
        foreach ($ids as $index => $id) {
            $this->assertDatabaseHas('appointments', ['id' => $id, 'wedding_id' => $wedding->id, 'wedding_vendor_id' => $vendor->id,
                'appointment_date' => '2027-01-'.(16 + $index), 'start_time' => '06:30:31', 'duration' => 60,
                'title' => 'Preserved '.['upcoming', 'ongoing', 'completed', 'cancelled'][$index], 'description' => 'Original description', 'location' => 'Original location',
                'created_at' => '2026-01-01 01:02:03', 'updated_at' => '2026-01-02 04:05:06',
                'reminder_preset' => 'none', 'is_cancelled' => $index === 3, 'recurrence_group_id' => null, 'recurrence_sequence' => null]);
        }
        expect(Schema::hasColumn('appointments', 'start_at'))->toBeFalse();
        expect(fn () => $finalize->down())->toThrow(LogicException::class);
        expect(fn () => $finalize->up())->toThrow(LogicException::class);
    } finally {
        DB::table('appointments')->whereIn('id', $ids)->delete();
        if (Schema::hasColumn('appointments', 'start_at')) {
            $finalize->up();
        }
        $category = $vendor->budgetCategory;
        $vendor->delete();
        $category->delete();
        $wedding->forceDelete();
        DB::beginTransaction();
    }
});

test('partial DDL refuses silent resume and supports an explicit empty schema recovery', function () {
    $prepare = require database_path('migrations/2026_10_18_103806_prepare_appointment_schedule_fields.php');
    $finalize = require database_path('migrations/2026_10_18_103808_finalize_appointment_schedule_fields.php');
    DB::rollBack();
    expect(DB::table('appointments')->count())->toBe(0);
    try {
        $finalize->down();
        $prepare->down();
        DB::statement('ALTER TABLE appointments ADD appointment_date DATE NULL');
        expect(fn () => $prepare->up())->toThrow(LogicException::class, 'partially applied');
        expect(Schema::hasColumn('appointments', 'start_time'))->toBeFalse();
        DB::statement('ALTER TABLE appointments DROP appointment_date');
        $prepare->up();
        $finalize->up();
        expect(Schema::hasColumn('appointments', 'start_at'))->toBeFalse();
    } finally {
        if (Schema::hasColumn('appointments', 'start_at')) {
            if (Schema::hasColumn('appointments', 'appointment_date') && ! Schema::hasColumn('appointments', 'start_time')) {
                DB::statement('ALTER TABLE appointments DROP appointment_date');
            }
            if (! Schema::hasColumn('appointments', 'appointment_date')) {
                $prepare->up();
            }$finalize->up();
        }
        DB::beginTransaction();
    }
});

test('actual migrator records expansion but never records an ambiguous backfill as completed', function () {
    $prepareName = '2026_10_18_103806_prepare_appointment_schedule_fields';
    $backfillName = '2026_10_18_103807_backfill_appointment_schedule_fields';
    $finalName = '2026_10_18_103808_finalize_appointment_schedule_fields';
    $paths = array_map(fn (string $name): string => 'database/migrations/'.$name.'.php', [$prepareName, $backfillName, $finalName]);
    $prepare = require database_path('migrations/'.$prepareName.'.php');
    $final = require database_path('migrations/'.$finalName.'.php');
    DB::rollBack();
    expect(DB::table('appointments')->count())->toBe(0);
    $wedding = Wedding::factory()->create();
    $id = null;
    try {
        $final->down();
        $prepare->down();
        DB::table('migrations')->whereIn('migration', [$prepareName, $backfillName, $finalName])->delete();
        $id = DB::table('appointments')->insertGetId(['wedding_id' => $wedding->id, 'title' => 'Unmapped source', 'location' => 'Venue', 'start_at' => '2027-01-15 23:59:31', 'duration' => 60, 'status' => 'unknown', 'recurrence_enabled' => false, 'reminder_enabled' => false]);
        expect(fn () => Artisan::call('migrate', ['--path' => $paths, '--force' => true, '--no-interaction' => true]))->toThrow(LogicException::class);
        $this->assertDatabaseHas('migrations', ['migration' => $prepareName]);
        $this->assertDatabaseMissing('migrations', ['migration' => $backfillName]);
        $this->assertDatabaseMissing('migrations', ['migration' => $finalName]);
        $this->assertDatabaseHas('appointments', ['id' => $id, 'start_at' => '2027-01-15 23:59:31', 'appointment_date' => null, 'status' => 'unknown']);
    } finally {
        if ($id !== null) {
            DB::table('appointments')->where('id', $id)->delete();
        }
        Artisan::call('migrate', ['--path' => $paths, '--force' => true, '--no-interaction' => true]);
        $wedding->forceDelete();
        DB::beginTransaction();
    }
    $this->assertDatabaseHas('migrations', ['migration' => $backfillName]);
    $this->assertDatabaseHas('migrations', ['migration' => $finalName]);
});
