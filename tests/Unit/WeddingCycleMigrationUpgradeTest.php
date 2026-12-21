<?php

use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('cycle migration preserves populated wedding rows and supplies default', function () {
    $definition = DB::selectOne('SHOW CREATE TABLE weddings');
    DB::statement(preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $definition->{'Create Table'}));
    try {
        DB::statement('ALTER TABLE weddings DROP COLUMN planning_cycle_version');
        $wedding = Wedding::factory()->make(['wedding_name' => 'Preserved Wedding']);
        unset($wedding->planning_cycle_version);
        $wedding->save();
        $migration = require database_path('migrations/2026_11_13_121051_add_planning_cycle_version_to_weddings_table.php');
        $migration->up();
        $row = DB::table('weddings')->where('id', $wedding->id)->first();
        expect($row->wedding_name)->toBe('Preserved Wedding')->and((string) $row->planning_cycle_version)->toBe('1');
    } finally {
        DB::statement('DROP TEMPORARY TABLE weddings');
    }
});
