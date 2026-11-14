<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function createGuestRsvpWedding(): int
{
    return (int) DB::table('weddings')->insertGetId([
        'wedding_name' => 'Rani and Dimas Wedding',
        'bride_name' => 'Rani',
        'groom_name' => 'Dimas',
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-12',
        'rsvp_deadline_days_before' => 14,
        'onboarding_status' => 'not_started',
        'venue' => 'Gedung Serbaguna',
        'address' => 'Jl. Mawar No. 1',
        'city' => 'Jakarta',
    ]);
}

function createGuest(int $weddingId): int
{
    return (int) DB::table('guests')->insertGetId([
        'wedding_id' => $weddingId,
        'name' => 'Ayu Pratama',
        'created_at' => '2027-05-01 10:00:00',
    ]);
}

function createRsvp(int $guestId): int
{
    return (int) DB::table('rsvps')->insertGetId([
        'guest_id' => $guestId,
        'attendance_status' => 'hadir',
        'change_count' => 0,
        'responded_at' => '2027-05-02 11:00:00',
    ]);
}

function guestRsvpColumn(string $table, string $column): object
{
    return DB::table('information_schema.columns')
        ->selectRaw('DATA_TYPE as data_type, COLUMN_TYPE as column_type, IS_NULLABLE as is_nullable, COLUMN_DEFAULT as column_default, EXTRA as extra')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', $table)
        ->where('column_name', $column)
        ->firstOrFail();
}

test('uses the dedicated MySQL testing database', function () {
    expect(app()->environment('testing'))->toBeTrue();
    expect(config('database.default'))->toBe('mysql');
    expect(DB::getDatabaseName())->toBe('wedding_planner_testing');
});

test('runs guest and rsvp migrations in dependency order', function () {
    $migrations = [
        '2026_09_11_025417_create_weddings_table',
        '2026_09_11_074516_create_guests_table',
        '2026_09_11_074523_create_rsvps_table',
    ];

    $executedMigrations = DB::table('migrations')
        ->whereIn('migration', $migrations)
        ->orderBy('id')
        ->pluck('migration')
        ->all();

    expect($executedMigrations)->toBe($migrations);
    expect(Schema::hasTable('guests'))->toBeTrue();
    expect(Schema::hasTable('rsvps'))->toBeTrue();
});

test('creates the approved guest and rsvp column types and nullability', function () {
    $expectedColumns = [
        'guests' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'name' => ['varchar', 'varchar(255)', 'NO', ''],
            'guest_group' => ['varchar', 'varchar(255)', 'YES', ''],
            'relationship' => ['varchar', 'varchar(255)', 'YES', ''],
            'notes' => ['text', 'text', 'YES', ''],
            'created_at' => ['datetime', 'datetime', 'NO', ''],
            'phone_number' => ['varchar', 'varchar(255)', 'YES', ''],
            'email' => ['varchar', 'varchar(255)', 'YES', ''],
        ],
        'rsvps' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'guest_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'attendance_status' => ['varchar', 'varchar(255)', 'NO', ''],
            'change_count' => ['int', 'int', 'NO', ''],
            'responded_at' => ['datetime', 'datetime', 'NO', ''],
            'pax_confirmed' => ['int', 'int', 'YES', ''],
            'confirmed_at' => ['datetime', 'datetime', 'YES', ''],
        ],
    ];

    foreach ($expectedColumns as $table => $columns) {
        foreach ($columns as $column => [$dataType, $columnType, $nullable, $extra]) {
            $actual = guestRsvpColumn($table, $column);

            expect($actual->data_type)->toBe($dataType);
            expect($actual->column_type)->toBe($columnType);
            expect($actual->is_nullable)->toBe($nullable);
            expect($actual->column_default)->toBeNull();
            expect($actual->extra)->toBe($extra);
        }
    }
});

test('creates approved primary keys, foreign keys, referential actions, and rsvp uniqueness', function () {
    $primaryKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['guests', 'rsvps'])
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('table_name')
        ->get()
        ->mapWithKeys(fn (object $key): array => [$key->table_name => $key->column_name])
        ->all();
    $foreignKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name, CONSTRAINT_NAME as constraint_name, REFERENCED_TABLE_NAME as referenced_table_name, REFERENCED_COLUMN_NAME as referenced_column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['guests', 'rsvps'])
        ->whereNotNull('referenced_table_name')
        ->orderBy('table_name')
        ->orderBy('column_name')
        ->get();
    $deleteRules = DB::table('information_schema.referential_constraints')
        ->selectRaw('CONSTRAINT_NAME as constraint_name, DELETE_RULE as delete_rule')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['guests', 'rsvps'])
        ->pluck('delete_rule', 'constraint_name');
    $uniqueIndexes = DB::table('information_schema.statistics')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['guests', 'rsvps'])
        ->where('non_unique', 0)
        ->where('index_name', '!=', 'PRIMARY')
        ->orderBy('table_name')
        ->orderBy('index_name')
        ->orderBy('seq_in_index')
        ->get()
        ->map(fn (object $index): array => [$index->table_name, $index->column_name])
        ->all();

    expect($primaryKeys)->toBe([
        'guests' => 'id',
        'rsvps' => 'id',
    ]);
    expect($foreignKeys->map(fn (object $key): array => [
        $key->table_name,
        $key->column_name,
        $key->referenced_table_name,
        $key->referenced_column_name,
        $deleteRules->get($key->constraint_name),
    ])->all())->toBe([
        ['guests', 'wedding_id', 'weddings', 'id', 'RESTRICT'],
        ['rsvps', 'guest_id', 'guests', 'id', 'RESTRICT'],
    ]);
    expect($uniqueIndexes)->toBe([
        ['guests', 'wedding_id'],
        ['guests', 'phone_normalized'],
        ['rsvps', 'guest_id'],
    ]);
});

test('rejects invalid foreign keys and missing required guest and rsvp values', function () {
    $weddingId = createGuestRsvpWedding();
    $guestId = createGuest($weddingId);

    expect(fn () => DB::table('guests')->insert([
        'wedding_id' => 999999,
        'name' => 'Ayu Pratama',
        'created_at' => '2027-05-01 10:00:00',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('rsvps')->insert([
        'guest_id' => 999999,
        'attendance_status' => 'hadir',
        'change_count' => 0,
        'responded_at' => '2027-05-02 11:00:00',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('guests')->insert([
        'wedding_id' => $weddingId,
        'name' => 'Ayu Pratama',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('rsvps')->insert([
        'guest_id' => $guestId,
        'change_count' => 0,
        'responded_at' => '2027-05-02 11:00:00',
    ]))->toThrow(QueryException::class);
});

test('allows nullable guest and rsvp fields to be empty', function () {
    $weddingId = createGuestRsvpWedding();
    $guestId = createGuest($weddingId);
    $rsvpId = createRsvp($guestId);

    $this->assertDatabaseHas('guests', [
        'id' => $guestId,
        'guest_group' => null,
        'relationship' => null,
        'notes' => null,
        'phone_number' => null,
        'email' => null,
    ]);
    $this->assertDatabaseHas('rsvps', [
        'id' => $rsvpId,
        'pax_confirmed' => null,
        'confirmed_at' => null,
    ]);
});

test('rejects deletion of referenced weddings and guests', function () {
    $weddingId = createGuestRsvpWedding();
    $guestId = createGuest($weddingId);
    createRsvp($guestId);

    expect(fn () => DB::table('weddings')->where('id', $weddingId)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('guests')->where('id', $guestId)->delete())->toThrow(QueryException::class);
});

test('rejects a second rsvp for the same guest', function () {
    $weddingId = createGuestRsvpWedding();
    $guestId = createGuest($weddingId);
    createRsvp($guestId);

    expect(fn () => createRsvp($guestId))->toThrow(QueryException::class);
});

test('does not add unapproved guest or rsvp columns', function () {
    $expectedColumns = [
        'guests' => ['id', 'wedding_id', 'name', 'guest_group', 'relationship', 'notes', 'created_at', 'phone_number', 'email', 'phone_normalized', 'phone_verified_at', 'removed_at', 'removal_reason_code', 'moderation_version', 'requires_reconfirmation', 'reconfirmation_generation', 'reconfirmation_issued_at', 'reconfirmation_expires_at', 'reconfirmation_consumed_at', 'reconfirmation_reserved_pax'],
        'rsvps' => ['id', 'guest_id', 'attendance_status', 'change_count', 'responded_at', 'pax_confirmed', 'confirmed_at'],
    ];

    foreach ($expectedColumns as $table => $columns) {
        $actualColumns = DB::table('information_schema.columns')
            ->selectRaw('COLUMN_NAME as column_name')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->orderBy('ordinal_position')
            ->pluck('column_name')
            ->all();

        sort($actualColumns);
        sort($columns);
        expect($actualColumns)->toBe($columns);
    }
});
