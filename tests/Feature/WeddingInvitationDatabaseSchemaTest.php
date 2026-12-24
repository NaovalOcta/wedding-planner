<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function createWeddingInvitationUser(string $email): int
{
    return (int) DB::table('users')->insertGetId([
        'name' => 'Wedding Invitation User',
        'email' => $email,
        'password' => 'password',
        'created_at' => '2027-05-01 10:00:00',
        'updated_at' => '2027-05-01 10:00:00',
    ]);
}

function createWeddingInvitationWedding(): int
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

function createWeddingInvitation(
    int $weddingId,
    int $invitedUserId,
    int $invitedByUserId,
    array $attributes = [],
): int {
    return (int) DB::table('wedding_invitations')->insertGetId(array_merge([
        'wedding_id' => $weddingId,
        'invited_user_id' => $invitedUserId,
        'invited_by_user_id' => $invitedByUserId,
        'code_hash' => str_repeat('a', 64),
        'expires_at' => '2027-05-01 10:30:00',
    ], $attributes));
}

function weddingInvitationColumn(string $column): object
{
    return DB::table('information_schema.columns')
        ->selectRaw('DATA_TYPE as data_type, COLUMN_TYPE as column_type, IS_NULLABLE as is_nullable, COLUMN_DEFAULT as column_default, EXTRA as extra')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'wedding_invitations')
        ->where('column_name', $column)
        ->firstOrFail();
}

test('uses the dedicated MySQL testing database', function () {
    expect(app()->environment('testing'))->toBeTrue();
    expect(config('database.default'))->toBe('mysql');
    expect(DB::getDatabaseName())->toBe('wedding_planner_testing');
});

test('runs the wedding invitation migration after its dependencies', function () {
    $migrations = [
        '0001_01_01_000000_create_users_table',
        '2026_09_11_025417_create_weddings_table',
        '2026_09_20_013143_create_wedding_invitations_table',
    ];

    $executedMigrations = DB::table('migrations')
        ->whereIn('migration', $migrations)
        ->orderBy('id')
        ->pluck('migration')
        ->all();

    expect($executedMigrations)->toBe($migrations);
    expect(Schema::hasTable('wedding_invitations'))->toBeTrue();
});

test('creates the approved wedding invitation column types and nullability', function () {
    $expectedColumns = [
        'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
        'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
        'invited_user_id' => ['bigint', 'bigint unsigned', 'NO', ''],
        'invited_by_user_id' => ['bigint', 'bigint unsigned', 'NO', ''],
        'code_hash' => ['char', 'char(64)', 'NO', ''],
        'expires_at' => ['datetime', 'datetime', 'NO', ''],
        'accepted_at' => ['datetime', 'datetime', 'YES', ''],
        'revoked_at' => ['datetime', 'datetime', 'YES', ''],
        'created_at' => ['timestamp', 'timestamp', 'YES', ''],
        'updated_at' => ['timestamp', 'timestamp', 'YES', ''],
    ];

    foreach ($expectedColumns as $column => [$dataType, $columnType, $nullable, $extra]) {
        $actual = weddingInvitationColumn($column);

        expect($actual->data_type)->toBe($dataType);
        expect($actual->column_type)->toBe($columnType);
        expect($actual->is_nullable)->toBe($nullable);
        expect($actual->column_default)->toBeNull();
        expect($actual->extra)->toBe($extra);
    }
});

test('creates the approved keys, foreign keys, referential actions, and indexes', function () {
    $primaryKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('COLUMN_NAME as column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->where('table_name', 'wedding_invitations')
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('ordinal_position')
        ->pluck('column_name')
        ->all();
    $foreignKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('COLUMN_NAME as column_name, CONSTRAINT_NAME as constraint_name, REFERENCED_TABLE_NAME as referenced_table_name, REFERENCED_COLUMN_NAME as referenced_column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->where('table_name', 'wedding_invitations')
        ->whereNotNull('referenced_table_name')
        ->orderBy('column_name')
        ->get();
    $deleteRules = DB::table('information_schema.referential_constraints')
        ->selectRaw('CONSTRAINT_NAME as constraint_name, DELETE_RULE as delete_rule')
        ->where('constraint_schema', DB::getDatabaseName())
        ->where('table_name', 'wedding_invitations')
        ->pluck('delete_rule', 'constraint_name');
    $indexes = DB::table('information_schema.statistics')
        ->selectRaw('INDEX_NAME as index_name, COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'wedding_invitations')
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
        ['invited_by_user_id', 'users', 'id', 'RESTRICT'],
        ['invited_user_id', 'users', 'id', 'RESTRICT'],
        ['wedding_id', 'weddings', 'id', 'RESTRICT'],
    ]);
    expect($indexes)->toBe([
        'code_hash',
        'invited_by_user_id',
        'invited_user_id',
        'wedding_id',
    ]);
});

test('rejects invalid parents and missing required invitation values', function () {
    $weddingId = createWeddingInvitationWedding();
    $invitedUserId = createWeddingInvitationUser('invited@example.test');
    $invitedByUserId = createWeddingInvitationUser('inviter@example.test');

    expect(fn () => createWeddingInvitation(999999, $invitedUserId, $invitedByUserId))->toThrow(QueryException::class);
    expect(fn () => createWeddingInvitation($weddingId, 999999, $invitedByUserId))->toThrow(QueryException::class);
    expect(fn () => createWeddingInvitation($weddingId, $invitedUserId, 999999))->toThrow(QueryException::class);
    expect(fn () => DB::table('wedding_invitations')->insert([
        'wedding_id' => $weddingId,
        'invited_user_id' => $invitedUserId,
        'invited_by_user_id' => $invitedByUserId,
        'code_hash' => str_repeat('b', 64),
        'expires_at' => null,
    ]))->toThrow(QueryException::class);
});

test('allows invitation history for the same wedding and invited user', function () {
    $weddingId = createWeddingInvitationWedding();
    $invitedUserId = createWeddingInvitationUser('history-invited@example.test');
    $invitedByUserId = createWeddingInvitationUser('history-inviter@example.test');
    $revokedInvitationId = createWeddingInvitation($weddingId, $invitedUserId, $invitedByUserId, [
        'revoked_at' => '2027-05-01 10:15:00',
    ]);
    $pendingInvitationId = createWeddingInvitation($weddingId, $invitedUserId, $invitedByUserId, [
        'code_hash' => str_repeat('b', 64),
    ]);

    $this->assertDatabaseHas('wedding_invitations', [
        'id' => $revokedInvitationId,
        'accepted_at' => null,
        'revoked_at' => '2027-05-01 10:15:00',
    ]);
    $this->assertDatabaseHas('wedding_invitations', [
        'id' => $pendingInvitationId,
        'accepted_at' => null,
        'revoked_at' => null,
    ]);
});

test('rejects duplicate invitation code hashes', function () {
    $weddingId = createWeddingInvitationWedding();
    $invitedUserId = createWeddingInvitationUser('duplicate-invited@example.test');
    $invitedByUserId = createWeddingInvitationUser('duplicate-inviter@example.test');
    createWeddingInvitation($weddingId, $invitedUserId, $invitedByUserId);

    expect(fn () => createWeddingInvitation($weddingId, $invitedUserId, $invitedByUserId))->toThrow(QueryException::class);
});

test('rejects deletion of referenced invitation parents', function () {
    $weddingId = createWeddingInvitationWedding();
    $invitedUserId = createWeddingInvitationUser('delete-invited@example.test');
    $invitedByUserId = createWeddingInvitationUser('delete-inviter@example.test');
    createWeddingInvitation($weddingId, $invitedUserId, $invitedByUserId);

    expect(fn () => DB::table('weddings')->where('id', $weddingId)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('users')->where('id', $invitedUserId)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('users')->where('id', $invitedByUserId)->delete())->toThrow(QueryException::class);
});

test('does not add unapproved wedding invitation columns', function () {
    $actualColumns = DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'wedding_invitations')
        ->orderBy('ordinal_position')
        ->pluck('column_name')
        ->all();

    expect($actualColumns)->toBe([
        'id',
        'wedding_id',
        'invited_user_id',
        'invited_by_user_id',
        'code_hash',
        'expires_at',
        'accepted_at',
        'revoked_at',
        'created_at',
        'updated_at',
    ]);
});
