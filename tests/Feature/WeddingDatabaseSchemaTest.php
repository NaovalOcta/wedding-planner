<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function createWedding(array $attributes = []): int
{
    return (int) DB::table('weddings')->insertGetId(array_merge([
        'wedding_name' => 'Rani and Dimas Wedding',
        'bride_name' => 'Rani',
        'groom_name' => 'Dimas',
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-12',
        'rsvp_deadline_days_before' => 14,
        'onboarding_status' => null,
        'venue' => 'Gedung Serbaguna',
        'address' => 'Jl. Mawar No. 1',
        'city' => 'Jakarta',
    ], $attributes));
}

function weddingColumn(string $table, string $column): object
{
    return DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name, DATA_TYPE as data_type, COLUMN_TYPE as column_type, IS_NULLABLE as is_nullable, COLUMN_DEFAULT as column_default, EXTRA as extra')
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

test('creates the approved wedding foundation column types and nullability', function () {
    $expectedColumns = [
        'weddings' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'wedding_name' => ['varchar', 'varchar(255)', 'NO', ''],
            'bride_name' => ['varchar', 'varchar(255)', 'NO', ''],
            'groom_name' => ['varchar', 'varchar(255)', 'NO', ''],
            'wedding_date' => ['date', 'date', 'NO', ''],
            'wedding_end_date' => ['date', 'date', 'NO', ''],
            'description' => ['text', 'text', 'YES', ''],
            'status' => ['varchar', 'varchar(255)', 'YES', ''],
            'rsvp_deadline_days_before' => ['int', 'int unsigned', 'NO', ''],
            'onboarding_status' => ['varchar', 'varchar(255)', 'YES', ''],
            'initial_guest_count' => ['int', 'int unsigned', 'YES', ''],
            'venue' => ['varchar', 'varchar(255)', 'NO', ''],
            'address' => ['varchar', 'varchar(255)', 'NO', ''],
            'city' => ['varchar', 'varchar(255)', 'NO', ''],
            'created_at' => ['timestamp', 'timestamp', 'YES', ''],
            'updated_at' => ['timestamp', 'timestamp', 'YES', ''],
            'deleted_at' => ['timestamp', 'timestamp', 'YES', ''],
        ],
        'budget_categories' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'name' => ['varchar', 'varchar(255)', 'NO', ''],
        ],
        'wedding_members' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'user_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'role' => ['varchar', 'varchar(255)', 'NO', ''],
        ],
    ];

    foreach ($expectedColumns as $table => $columns) {
        foreach ($columns as $column => [$dataType, $columnType, $nullable, $extra]) {
            $actual = weddingColumn($table, $column);

            expect($actual->data_type)->toBe($dataType);
            expect($actual->column_type)->toBe($columnType);
            expect($actual->is_nullable)->toBe($nullable);
            expect($actual->column_default)->toBe($table === 'weddings' && $column === 'rsvp_deadline_days_before' ? '15' : null);
            expect($actual->extra)->toBe($extra);
        }
    }
});

test('creates the approved primary, foreign, and unique constraints', function () {
    $primaryKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['weddings', 'budget_categories', 'wedding_members'])
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('table_name')
        ->orderBy('ordinal_position')
        ->get()
        ->mapWithKeys(fn (object $key): array => [$key->table_name => $key->column_name])
        ->all();

    $foreignKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('COLUMN_NAME as column_name, REFERENCED_TABLE_NAME as referenced_table_name, REFERENCED_COLUMN_NAME as referenced_column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->where('table_name', 'wedding_members')
        ->whereNotNull('referenced_table_name')
        ->orderBy('column_name')
        ->get()
        ->map(fn (object $key): array => [$key->column_name, $key->referenced_table_name, $key->referenced_column_name])
        ->all();

    $uniquePair = DB::table('information_schema.statistics')
        ->selectRaw('COLUMN_NAME as column_name, SEQ_IN_INDEX as seq_in_index')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'wedding_members')
        ->where('index_name', 'wedding_members_user_id_wedding_id_unique')
        ->where('non_unique', 0)
        ->orderBy('seq_in_index')
        ->get()
        ->pluck('column_name')
        ->all();

    expect($primaryKeys)->toBe([
        'budget_categories' => 'id',
        'wedding_members' => 'id',
        'weddings' => 'id',
    ]);
    expect($foreignKeys)->toBe([
        ['user_id', 'users', 'id'],
        ['wedding_id', 'weddings', 'id'],
    ]);
    expect($uniquePair)->toBe(['user_id', 'wedding_id']);
});

test('allows approved nullable Wedding fields to be null', function () {
    $weddingId = createWedding([
        'description' => null,
        'status' => null,
        'onboarding_status' => null,
        'initial_guest_count' => null,
    ]);

    $this->assertDatabaseHas('weddings', [
        'id' => $weddingId,
        'description' => null,
        'status' => null,
        'onboarding_status' => null,
        'initial_guest_count' => null,
    ]);
});

test('rejects missing required foundation values', function () {
    $user = User::factory()->create();
    $weddingId = createWedding();

    expect(fn () => DB::table('weddings')->insert([
        'bride_name' => 'Rani',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('weddings')->insert([
        'wedding_name' => 'Rani and Dimas Wedding',
        'bride_name' => 'Rani',
        'groom_name' => 'Dimas',
        'wedding_date' => '2027-06-12',
        'rsvp_deadline_days_before' => 14,
        'onboarding_status' => 'not_started',
        'venue' => 'Gedung Serbaguna',
        'address' => 'Jl. Mawar No. 1',
        'city' => 'Jakarta',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('budget_categories')->insert([
        'name' => null,
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('wedding_members')->insert([
        'user_id' => $user->id,
        'wedding_id' => $weddingId,
    ]))->toThrow(QueryException::class);
});

test('enforces membership uniqueness and foreign keys', function () {
    $user = User::factory()->create();
    $weddingId = createWedding();

    DB::table('wedding_members')->insert([
        'user_id' => $user->id,
        'wedding_id' => $weddingId,
        'role' => 'owner',
    ]);

    expect(fn () => DB::table('wedding_members')->insert([
        'user_id' => $user->id,
        'wedding_id' => $weddingId,
        'role' => 'member',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('wedding_members')->insert([
        'user_id' => 999999,
        'wedding_id' => $weddingId,
        'role' => 'member',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('wedding_members')->insert([
        'user_id' => $user->id,
        'wedding_id' => 999999,
        'role' => 'member',
    ]))->toThrow(QueryException::class);
    expect(fn () => $user->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('weddings')->where('id', $weddingId)->delete())->toThrow(QueryException::class);
});

test('enforces one owned Wedding per user while allowing multiple member relationships', function () {
    $user = User::factory()->create();
    $firstWedding = createWedding();
    $secondWedding = createWedding(['wedding_name' => 'Second Wedding']);
    $thirdWedding = createWedding(['wedding_name' => 'Third Wedding']);

    DB::table('wedding_members')->insert([
        'user_id' => $user->id,
        'wedding_id' => $firstWedding,
        'role' => 'owner',
    ]);

    expect(fn () => DB::table('wedding_members')->insert([
        'user_id' => $user->id,
        'wedding_id' => $secondWedding,
        'role' => 'owner',
    ]))->toThrow(QueryException::class);

    DB::table('wedding_members')->insert([
        ['user_id' => $user->id, 'wedding_id' => $secondWedding, 'role' => 'member'],
        ['user_id' => $user->id, 'wedding_id' => $thirdWedding, 'role' => 'member'],
    ]);

    expect(DB::table('wedding_members')->where('user_id', $user->id)->count())->toBe(3);
});

test('does not add remaining deferred User fields or extra BudgetCategory fields', function () {
    $userColumns = DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'users')
        ->pluck('column_name')
        ->all();
    $budgetCategoryColumns = DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'budget_categories')
        ->orderBy('ordinal_position')
        ->pluck('column_name')
        ->all();
    $weddingMemberColumns = DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'wedding_members')
        ->orderBy('ordinal_position')
        ->pluck('column_name')
        ->all();
    $budgetCategoryUniqueIndexes = DB::table('information_schema.statistics')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'budget_categories')
        ->where('non_unique', 0)
        ->where('index_name', '!=', 'PRIMARY')
        ->count();

    expect($userColumns)->not->toContain(
        'phone_number',
        'authentication_method',
        'provider_identity',
        'account_status',
        'deactivated_at'
    );
    expect($userColumns)->not->toContain(
        'display_name',
        'email_verification_status'
    );
    expect($budgetCategoryColumns)->toBe([
        'id',
        'name',
        'wedding_id',
        'category_scope_id',
    ]);
    expect($weddingMemberColumns)->toBe([
        'id',
        'user_id',
        'wedding_id',
        'role',
        'owner_user_id',
    ]);
    expect($budgetCategoryUniqueIndexes)->toBe(2);
});

test('creates the approved nullable profile photo column for users', function () {
    $profilePhoto = weddingColumn('users', 'profile_photo');

    expect($profilePhoto->data_type)->toBe('varchar');
    expect($profilePhoto->column_type)->toBe('varchar(255)');
    expect($profilePhoto->is_nullable)->toBe('YES');
    expect($profilePhoto->column_default)->toBeNull();
    expect($profilePhoto->extra)->toBe('');
});

test('removes wedding_time and maintains wedding date range and soft delete columns', function () {
    $weddingColumns = DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'weddings')
        ->pluck('column_name')
        ->all();

    expect($weddingColumns)
        ->toContain('wedding_date', 'wedding_end_date', 'deleted_at')
        ->not->toContain('wedding_time');
});

test('persists single day and multi day wedding date ranges', function () {
    $singleDayId = createWedding([
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-12',
    ]);
    $multiDayId = createWedding([
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-14',
    ]);

    $this->assertDatabaseHas('weddings', [
        'id' => $singleDayId,
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-12',
        'deleted_at' => null,
    ]);
    $this->assertDatabaseHas('weddings', [
        'id' => $multiDayId,
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-14',
        'deleted_at' => null,
    ]);
});

test('backfills wedding_end_date from wedding_date and handles date migration cycle', function () {
    $dateMigration = require database_path('migrations/2026_09_21_153624_update_wedding_date_columns_on_weddings_table.php');

    try {
        $dateMigration->down();

        expect(Schema::hasColumn('weddings', 'wedding_time'))->toBeTrue();
        expect(Schema::hasColumn('weddings', 'wedding_end_date'))->toBeFalse();

        $legacyWeddingId = (int) DB::table('weddings')->insertGetId([
            'wedding_name' => 'Legacy Wedding',
            'bride_name' => 'Legacy Bride',
            'groom_name' => 'Legacy Groom',
            'wedding_date' => '2027-08-20',
            'wedding_time' => '14:00:00',
            'rsvp_deadline_days_before' => 10,
            'onboarding_status' => 'not_started',
            'venue' => 'Legacy Venue',
            'address' => 'Legacy Address',
            'city' => 'Bandung',
        ]);

        $dateMigration->up();

        expect(Schema::hasColumn('weddings', 'wedding_end_date'))->toBeTrue();
        expect(Schema::hasColumn('weddings', 'wedding_time'))->toBeFalse();

        $migratedRow = DB::table('weddings')->where('id', $legacyWeddingId)->first();
        expect($migratedRow->wedding_date)->toBe('2027-08-20');
        expect($migratedRow->wedding_end_date)->toBe('2027-08-20');
    } finally {
        if (! Schema::hasColumn('weddings', 'wedding_end_date')) {
            $dateMigration->up();
        }
    }
});

test('handles wedding soft delete migration cycle', function () {
    $softDeleteMigration = require database_path('migrations/2026_09_21_153633_add_deleted_at_to_weddings_table.php');

    try {
        $softDeleteMigration->down();
        expect(Schema::hasColumn('weddings', 'deleted_at'))->toBeFalse();

        $softDeleteMigration->up();
        expect(Schema::hasColumn('weddings', 'deleted_at'))->toBeTrue();
    } finally {
        if (! Schema::hasColumn('weddings', 'deleted_at')) {
            $softDeleteMigration->up();
        }
    }
});
