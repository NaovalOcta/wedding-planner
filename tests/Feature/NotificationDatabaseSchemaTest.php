<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function createNotificationUser(): int
{
    return (int) DB::table('users')->insertGetId([
        'name' => 'Rani Pratama',
        'email' => 'rani@example.test',
        'password' => 'password',
        'created_at' => '2027-05-01 10:00:00',
        'updated_at' => '2027-05-01 10:00:00',
    ]);
}

function createNotificationWedding(): int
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

function createNotification(int $userId, int $weddingId): int
{
    return (int) DB::table('notifications')->insertGetId([
        'user_id' => $userId,
        'wedding_id' => $weddingId,
        'type' => 'appointment_reminder',
        'title' => 'Appointment reminder',
        'message' => 'Your catering tasting starts in one hour.',
        'read_status' => 'unread',
        'source_type' => 'appointment',
        'source_id' => 'appointment-1',
        'action_url' => '/appointments/1',
        'created_at' => '2027-05-01 10:00:00',
    ]);
}

function notificationColumn(string $column): object
{
    return DB::table('information_schema.columns')
        ->selectRaw('DATA_TYPE as data_type, COLUMN_TYPE as column_type, IS_NULLABLE as is_nullable, COLUMN_DEFAULT as column_default, EXTRA as extra')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'notifications')
        ->where('column_name', $column)
        ->firstOrFail();
}

test('uses the dedicated MySQL testing database', function () {
    expect(app()->environment('testing'))->toBeTrue();
    expect(config('database.default'))->toBe('mysql');
    expect(DB::getDatabaseName())->toBe('wedding_planner_testing');
});

test('runs the notification migration after user and wedding dependencies', function () {
    $migrations = [
        '0001_01_01_000000_create_users_table',
        '2026_09_11_025417_create_weddings_table',
        '2026_09_11_134343_create_notifications_table',
    ];

    $executedMigrations = DB::table('migrations')
        ->whereIn('migration', $migrations)
        ->orderBy('id')
        ->pluck('migration')
        ->all();

    expect($executedMigrations)->toBe($migrations);
    expect(Schema::hasTable('notifications'))->toBeTrue();
});

test('creates the approved notification column types and nullability', function () {
    $expectedColumns = [
        'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
        'user_id' => ['bigint', 'bigint unsigned', 'NO', ''],
        'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
        'type' => ['varchar', 'varchar(255)', 'NO', ''],
        'title' => ['varchar', 'varchar(255)', 'NO', ''],
        'message' => ['text', 'text', 'NO', ''],
        'read_status' => ['varchar', 'varchar(255)', 'NO', ''],
        'source_type' => ['varchar', 'varchar(255)', 'NO', ''],
        'source_id' => ['varchar', 'varchar(255)', 'NO', ''],
        'action_url' => ['varchar', 'varchar(255)', 'NO', ''],
        'created_at' => ['datetime', 'datetime', 'NO', ''],
        'read_at' => ['datetime', 'datetime', 'YES', ''],
    ];

    foreach ($expectedColumns as $column => [$dataType, $columnType, $nullable, $extra]) {
        $actual = notificationColumn($column);

        expect($actual->data_type)->toBe($dataType);
        expect($actual->column_type)->toBe($columnType);
        expect($actual->is_nullable)->toBe($nullable);
        expect($actual->column_default)->toBeNull();
        expect($actual->extra)->toBe($extra);
    }
});

test('creates approved notification keys, foreign keys, referential actions, and indexes', function () {
    $primaryKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('COLUMN_NAME as column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->where('table_name', 'notifications')
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('ordinal_position')
        ->pluck('column_name')
        ->all();
    $foreignKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('COLUMN_NAME as column_name, CONSTRAINT_NAME as constraint_name, REFERENCED_TABLE_NAME as referenced_table_name, REFERENCED_COLUMN_NAME as referenced_column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->where('table_name', 'notifications')
        ->whereNotNull('referenced_table_name')
        ->orderBy('column_name')
        ->get();
    $deleteRules = DB::table('information_schema.referential_constraints')
        ->selectRaw('CONSTRAINT_NAME as constraint_name, DELETE_RULE as delete_rule')
        ->where('constraint_schema', DB::getDatabaseName())
        ->where('table_name', 'notifications')
        ->pluck('delete_rule', 'constraint_name');
    $indexes = DB::table('information_schema.statistics')
        ->selectRaw('INDEX_NAME as index_name, COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'notifications')
        ->where('index_name', '!=', 'PRIMARY')
        ->orderBy('index_name')
        ->orderBy('seq_in_index')
        ->pluck('column_name')
        ->all();

    expect($primaryKeys)->toBe(['id']);
    expect($foreignKeys->map(fn (object $key): array => [
        $key->column_name,
        $key->referenced_table_name,
        $key->referenced_column_name,
        $deleteRules->get($key->constraint_name),
    ])->all())->toBe([
        ['user_id', 'users', 'id', 'RESTRICT'],
        ['wedding_id', 'weddings', 'id', 'RESTRICT'],
    ]);
    expect($indexes)->toBe(['user_id', 'wedding_id']);
});

test('rejects invalid parents and missing required notification values', function () {
    $userId = createNotificationUser();
    $weddingId = createNotificationWedding();

    expect(fn () => createNotification(999999, $weddingId))->toThrow(QueryException::class);
    expect(fn () => createNotification($userId, 999999))->toThrow(QueryException::class);
    expect(fn () => DB::table('notifications')->insert([
        'user_id' => $userId,
        'wedding_id' => $weddingId,
        'type' => 'appointment_reminder',
        'title' => 'Appointment reminder',
        'message' => 'Your catering tasting starts in one hour.',
        'source_type' => 'appointment',
        'source_id' => 'appointment-1',
        'action_url' => '/appointments/1',
        'created_at' => '2027-05-01 10:00:00',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('notifications')->insert([
        'user_id' => $userId,
        'wedding_id' => $weddingId,
        'type' => 'appointment_reminder',
        'title' => 'Appointment reminder',
        'message' => 'Your catering tasting starts in one hour.',
        'read_status' => 'unread',
        'source_type' => 'appointment',
        'source_id' => 'appointment-1',
        'action_url' => '/appointments/1',
    ]))->toThrow(QueryException::class);
});

test('allows read_at to be empty', function () {
    $userId = createNotificationUser();
    $weddingId = createNotificationWedding();
    $notificationId = createNotification($userId, $weddingId);

    $this->assertDatabaseHas('notifications', [
        'id' => $notificationId,
        'read_at' => null,
    ]);
});

test('rejects deletion of referenced notification parents', function () {
    $userId = createNotificationUser();
    $weddingId = createNotificationWedding();
    createNotification($userId, $weddingId);

    expect(fn () => DB::table('users')->where('id', $userId)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('weddings')->where('id', $weddingId)->delete())->toThrow(QueryException::class);
});

test('does not add unapproved notification columns', function () {
    $actualColumns = DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'notifications')
        ->orderBy('ordinal_position')
        ->pluck('column_name')
        ->all();

    expect($actualColumns)->toBe([
        'id',
        'user_id',
        'wedding_id',
        'type',
        'title',
        'message',
        'read_status',
        'source_type',
        'source_id',
        'action_url',
        'created_at',
        'read_at',
    ]);
});
