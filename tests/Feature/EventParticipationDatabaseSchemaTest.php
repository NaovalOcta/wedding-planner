<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function createEventParticipationWedding(): int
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

function createParticipationEvent(int $weddingId): int
{
    return (int) DB::table('events')->insertGetId([
        'wedding_id' => $weddingId,
        'title' => 'Akad Nikah',
        'status' => 'draft',
    ]);
}

function createParticipationGuest(int $weddingId): int
{
    return (int) DB::table('guests')->insertGetId([
        'wedding_id' => $weddingId,
        'name' => 'Ayu Pratama',
        'created_at' => '2027-05-01 10:00:00',
    ]);
}

function eventParticipationColumn(string $table, string $column): object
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

test('runs rundown and event participation migrations in dependency order', function () {
    $migrations = [
        '2026_09_11_054130_create_events_table',
        '2026_09_11_074516_create_guests_table',
        '2026_09_11_134202_create_rundown_items_table',
        '2026_09_11_134203_create_event_guest_table',
    ];

    $executedMigrations = DB::table('migrations')
        ->whereIn('migration', $migrations)
        ->orderBy('id')
        ->pluck('migration')
        ->all();

    expect($executedMigrations)->toBe($migrations);
    expect(Schema::hasTable('rundown_items'))->toBeTrue();
    expect(Schema::hasTable('event_guest'))->toBeTrue();
});

test('creates the approved rundown and event participation column types and nullability', function () {
    $expectedColumns = [
        'rundown_items' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'event_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'activity_name' => ['varchar', 'varchar(255)', 'NO', ''],
            'start_at' => ['datetime', 'datetime', 'NO', ''],
            'end_at' => ['datetime', 'datetime', 'NO', ''],
            'description' => ['text', 'text', 'YES', ''],
        ],
        'event_guest' => [
            'event_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'guest_id' => ['bigint', 'bigint unsigned', 'NO', ''],
        ],
    ];

    foreach ($expectedColumns as $table => $columns) {
        foreach ($columns as $column => [$dataType, $columnType, $nullable, $extra]) {
            $actual = eventParticipationColumn($table, $column);

            expect($actual->data_type)->toBe($dataType);
            expect($actual->column_type)->toBe($columnType);
            expect($actual->is_nullable)->toBe($nullable);
            expect($actual->column_default)->toBeNull();
            expect($actual->extra)->toBe($extra);
        }
    }
});

test('creates approved rundown and event participation keys and referential actions', function () {
    $primaryKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['rundown_items', 'event_guest'])
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('table_name')
        ->orderBy('ordinal_position')
        ->get()
        ->map(fn (object $key): array => [$key->table_name, $key->column_name])
        ->all();
    $foreignKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name, CONSTRAINT_NAME as constraint_name, REFERENCED_TABLE_NAME as referenced_table_name, REFERENCED_COLUMN_NAME as referenced_column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['rundown_items', 'event_guest'])
        ->whereNotNull('referenced_table_name')
        ->orderBy('table_name')
        ->orderBy('column_name')
        ->get();
    $deleteRules = DB::table('information_schema.referential_constraints')
        ->selectRaw('CONSTRAINT_NAME as constraint_name, DELETE_RULE as delete_rule')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['rundown_items', 'event_guest'])
        ->pluck('delete_rule', 'constraint_name');

    expect($primaryKeys)->toBe([
        ['event_guest', 'event_id'],
        ['event_guest', 'guest_id'],
        ['rundown_items', 'id'],
    ]);
    expect($foreignKeys->map(fn (object $key): array => [
        $key->table_name,
        $key->column_name,
        $key->referenced_table_name,
        $key->referenced_column_name,
        $deleteRules->get($key->constraint_name),
    ])->all())->toBe([
        ['event_guest', 'event_id', 'events', 'id', 'CASCADE'],
        ['event_guest', 'guest_id', 'guests', 'id', 'CASCADE'],
        ['rundown_items', 'event_id', 'events', 'id', 'RESTRICT'],
    ]);
});

test('rejects invalid event and guest references and missing required rundown values', function () {
    $weddingId = createEventParticipationWedding();
    $eventId = createParticipationEvent($weddingId);
    $guestId = createParticipationGuest($weddingId);

    expect(fn () => DB::table('rundown_items')->insert([
        'event_id' => 999999,
        'activity_name' => 'Akad nikah',
        'start_at' => '2027-06-12 10:00:00',
        'end_at' => '2027-06-12 11:00:00',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('event_guest')->insert([
        'event_id' => 999999,
        'guest_id' => $guestId,
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('event_guest')->insert([
        'event_id' => $eventId,
        'guest_id' => 999999,
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('rundown_items')->insert([
        'event_id' => $eventId,
        'activity_name' => 'Akad nikah',
        'start_at' => '2027-06-12 10:00:00',
    ]))->toThrow(QueryException::class);
});

test('allows nullable rundown descriptions and rejects duplicate event guest pairs', function () {
    $weddingId = createEventParticipationWedding();
    $eventId = createParticipationEvent($weddingId);
    $guestId = createParticipationGuest($weddingId);
    $rundownItemId = (int) DB::table('rundown_items')->insertGetId([
        'event_id' => $eventId,
        'activity_name' => 'Akad nikah',
        'start_at' => '2027-06-12 10:00:00',
        'end_at' => '2027-06-12 11:00:00',
    ]);

    DB::table('event_guest')->insert([
        'event_id' => $eventId,
        'guest_id' => $guestId,
    ]);

    $this->assertDatabaseHas('rundown_items', [
        'id' => $rundownItemId,
        'description' => null,
    ]);
    expect(fn () => DB::table('event_guest')->insert([
        'event_id' => $eventId,
        'guest_id' => $guestId,
    ]))->toThrow(QueryException::class);
});

test('restricts referenced events for rundown items and cascades event guest rows', function () {
    $weddingId = createEventParticipationWedding();
    $rundownEventId = createParticipationEvent($weddingId);
    $participationEventId = createParticipationEvent($weddingId);
    $guestId = createParticipationGuest($weddingId);

    DB::table('rundown_items')->insert([
        'event_id' => $rundownEventId,
        'activity_name' => 'Akad nikah',
        'start_at' => '2027-06-12 10:00:00',
        'end_at' => '2027-06-12 11:00:00',
    ]);
    DB::table('event_guest')->insert([
        'event_id' => $participationEventId,
        'guest_id' => $guestId,
    ]);

    expect(fn () => DB::table('events')->where('id', $rundownEventId)->delete())->toThrow(QueryException::class);

    DB::table('events')->where('id', $participationEventId)->delete();

    $this->assertDatabaseMissing('event_guest', [
        'event_id' => $participationEventId,
        'guest_id' => $guestId,
    ]);

    $eventId = createParticipationEvent($weddingId);
    DB::table('event_guest')->insert([
        'event_id' => $eventId,
        'guest_id' => $guestId,
    ]);

    DB::table('guests')->where('id', $guestId)->delete();

    $this->assertDatabaseMissing('event_guest', [
        'event_id' => $eventId,
        'guest_id' => $guestId,
    ]);
});

test('does not add unapproved rundown or event participation columns', function () {
    $expectedColumns = [
        'rundown_items' => ['id', 'event_id', 'activity_name', 'start_at', 'end_at', 'description'],
        'event_guest' => ['event_id', 'guest_id'],
    ];

    foreach ($expectedColumns as $table => $columns) {
        $actualColumns = DB::table('information_schema.columns')
            ->selectRaw('COLUMN_NAME as column_name')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->orderBy('ordinal_position')
            ->pluck('column_name')
            ->all();

        expect($actualColumns)->toBe($columns);
    }
});
