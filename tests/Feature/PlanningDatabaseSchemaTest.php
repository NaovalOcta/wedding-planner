<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function createPlanningWedding(): int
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

function createPlanningChecklist(int $weddingId): int
{
    return (int) DB::table('checklists')->insertGetId([
        'wedding_id' => $weddingId,
        'title' => 'Persiapan Akad',
        'description' => 'Daftar persiapan akad nikah.',
    ]);
}

function createPlanningEvent(int $weddingId): int
{
    return (int) DB::table('events')->insertGetId([
        'wedding_id' => $weddingId,
        'title' => 'Akad Nikah',
        'status' => 'draft',
    ]);
}

function createPlanningTask(int $weddingId, ?int $checklistId = null, ?int $eventId = null): int
{
    return (int) DB::table('tasks')->insertGetId([
        'wedding_id' => $weddingId,
        'checklist_id' => $checklistId,
        'event_id' => $eventId,
        'title' => 'Pilih katering',
        'due_date' => '2027-05-01',
        'status' => 'todo',
        'priority' => 'high',
    ]);
}

function planningColumn(string $table, string $column): object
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

test('runs planning migrations in dependency order', function () {
    $migrations = [
        '2026_09_11_054129_create_checklists_table',
        '2026_09_11_054130_create_events_table',
        '2026_09_11_054131_create_tasks_table',
        '2026_10_03_142608_rename_name_to_title_on_checklists_table',
    ];

    $executedMigrations = DB::table('migrations')
        ->whereIn('migration', $migrations)
        ->orderBy('id')
        ->pluck('migration')
        ->all();

    expect($executedMigrations)->toBe($migrations);
    expect(Schema::hasTable('checklists'))->toBeTrue();
    expect(Schema::hasTable('events'))->toBeTrue();
    expect(Schema::hasTable('tasks'))->toBeTrue();
});

test('creates the approved planning column types and nullability', function () {
    $expectedColumns = [
        'checklists' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'title' => ['varchar', 'varchar(255)', 'NO', ''],
            'description' => ['text', 'text', 'NO', ''],
            'created_at' => ['timestamp', 'timestamp', 'YES', ''],
            'updated_at' => ['timestamp', 'timestamp', 'YES', ''],
        ],
        'events' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'title' => ['varchar', 'varchar(255)', 'NO', ''],
            'description' => ['text', 'text', 'YES', ''],
            'start_at' => ['datetime', 'datetime', 'YES', ''],
            'end_at' => ['datetime', 'datetime', 'YES', ''],
            'location' => ['varchar', 'varchar(255)', 'YES', ''],
            'status' => ['varchar', 'varchar(255)', 'NO', ''],
            'cancellation_reason' => ['text', 'text', 'YES', ''],
            'deleted_at' => ['timestamp', 'timestamp', 'YES', ''],
            'lock_version' => ['bigint', 'bigint unsigned', 'NO', ''],
        ],
        'tasks' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'checklist_id' => ['bigint', 'bigint unsigned', 'YES', ''],
            'event_id' => ['bigint', 'bigint unsigned', 'YES', ''],
            'title' => ['varchar', 'varchar(255)', 'NO', ''],
            'description' => ['text', 'text', 'YES', ''],
            'due_date' => ['date', 'date', 'NO', ''],
            'status' => ['varchar', 'varchar(255)', 'NO', ''],
            'priority' => ['varchar', 'varchar(255)', 'NO', ''],
            'completed_at' => ['datetime', 'datetime', 'YES', ''],
            'created_at' => ['timestamp', 'timestamp', 'YES', ''],
            'updated_at' => ['timestamp', 'timestamp', 'YES', ''],
        ],
    ];

    foreach ($expectedColumns as $table => $columns) {
        foreach ($columns as $column => [$dataType, $columnType, $nullable, $extra]) {
            $actual = planningColumn($table, $column);

            expect($actual->data_type)->toBe($dataType);
            expect($actual->column_type)->toBe($columnType);
            expect($actual->is_nullable)->toBe($nullable);
            expect($actual->column_default)->toBe($table === 'events' && $column === 'lock_version' ? '0' : null);
            expect($actual->extra)->toBe($extra);
        }
    }
});

test('creates approved primary keys, foreign keys, and referential actions', function () {
    $primaryKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['checklists', 'events', 'tasks'])
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('table_name')
        ->get()
        ->mapWithKeys(fn (object $key): array => [$key->table_name => $key->column_name])
        ->all();
    $foreignKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name, CONSTRAINT_NAME as constraint_name, REFERENCED_TABLE_NAME as referenced_table_name, REFERENCED_COLUMN_NAME as referenced_column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['checklists', 'events', 'tasks'])
        ->whereNotNull('referenced_table_name')
        ->orderBy('table_name')
        ->orderBy('column_name')
        ->get();
    $deleteRules = DB::table('information_schema.referential_constraints')
        ->selectRaw('CONSTRAINT_NAME as constraint_name, DELETE_RULE as delete_rule')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['checklists', 'events', 'tasks'])
        ->pluck('delete_rule', 'constraint_name');

    expect($primaryKeys)->toBe([
        'checklists' => 'id',
        'events' => 'id',
        'tasks' => 'id',
    ]);
    expect($foreignKeys->map(fn (object $key): array => [
        $key->table_name,
        $key->column_name,
        $key->referenced_table_name,
        $key->referenced_column_name,
        $deleteRules->get($key->constraint_name),
    ])->all())->toBe([
        ['checklists', 'wedding_id', 'weddings', 'id', 'RESTRICT'],
        ['events', 'wedding_id', 'weddings', 'id', 'RESTRICT'],
        ['tasks', 'checklist_id', 'checklists', 'id', 'CASCADE'],
        ['tasks', 'event_id', 'events', 'id', 'SET NULL'],
        ['tasks', 'wedding_id', 'weddings', 'id', 'RESTRICT'],
    ]);
});

test('rejects invalid foreign keys and missing required planning values', function () {
    $weddingId = createPlanningWedding();

    expect(fn () => DB::table('checklists')->insert([
        'wedding_id' => 999999,
        'title' => 'Persiapan Akad',
        'description' => 'Daftar persiapan akad nikah.',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('events')->insert([
        'wedding_id' => 999999,
        'title' => 'Akad Nikah',
        'status' => 'draft',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('tasks')->insert([
        'wedding_id' => $weddingId,
        'checklist_id' => 999999,
        'title' => 'Pilih katering',
        'due_date' => '2027-05-01',
        'status' => 'todo',
        'priority' => 'high',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('tasks')->insert([
        'wedding_id' => $weddingId,
        'event_id' => 999999,
        'title' => 'Pilih katering',
        'due_date' => '2027-05-01',
        'status' => 'todo',
        'priority' => 'high',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('checklists')->insert([
        'wedding_id' => $weddingId,
        'title' => 'Persiapan Akad',
        'description' => null,
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('events')->insert([
        'wedding_id' => $weddingId,
        'title' => 'Akad Nikah',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('tasks')->insert([
        'wedding_id' => $weddingId,
        'title' => 'Pilih katering',
        'due_date' => '2027-05-01',
        'status' => 'todo',
    ]))->toThrow(QueryException::class);
});

test('allows nullable planning fields and task links to be empty', function () {
    $weddingId = createPlanningWedding();
    $eventId = createPlanningEvent($weddingId);
    $taskId = createPlanningTask($weddingId);

    $this->assertDatabaseHas('events', [
        'id' => $eventId,
        'description' => null,
        'start_at' => null,
        'end_at' => null,
        'location' => null,
        'cancellation_reason' => null,
    ]);
    $this->assertDatabaseHas('tasks', [
        'id' => $taskId,
        'checklist_id' => null,
        'event_id' => null,
        'description' => null,
        'completed_at' => null,
    ]);
});

test('checklist deletion cascades only grouped tasks and event deletion preserves tasks', function () {
    $weddingId = createPlanningWedding();
    $checklistId = createPlanningChecklist($weddingId);
    $otherChecklistId = createPlanningChecklist($weddingId);
    $otherWeddingId = createPlanningWedding();
    $grouped = createPlanningTask($weddingId, $checklistId);
    $standalone = createPlanningTask($weddingId);
    $sibling = createPlanningTask($weddingId, $otherChecklistId);
    $foreign = createPlanningTask($otherWeddingId);
    $eventId = createPlanningEvent($weddingId);
    $eventTask = createPlanningTask($weddingId, null, $eventId);

    DB::table('checklists')->where('id', $checklistId)->delete();
    $this->assertDatabaseMissing('tasks', ['id' => $grouped]);
    foreach ([$standalone, $sibling, $foreign, $eventTask] as $id) {
        $this->assertDatabaseHas('tasks', ['id' => $id]);
    }
    DB::table('events')->where('id', $eventId)->delete();
    $this->assertDatabaseHas('tasks', ['id' => $eventTask, 'event_id' => null]);
});

test('does not add unapproved planning columns', function () {
    $expectedColumns = [
        'checklists' => ['id', 'wedding_id', 'title', 'description', 'created_at', 'updated_at'],
        'events' => ['id', 'wedding_id', 'title', 'description', 'start_at', 'end_at', 'location', 'status', 'cancellation_reason', 'deleted_at', 'lock_version'],
        'tasks' => ['id', 'wedding_id', 'checklist_id', 'event_id', 'title', 'description', 'due_date', 'status', 'priority', 'completed_at', 'created_at', 'updated_at'],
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

test('upgrades legacy checklist set null to cascade and restores rollback structure', function () {
    $migration = require database_path('migrations/2026_10_02_132801_update_task_checklist_delete_behavior.php');
    $deleteRule = fn (string $name): string => DB::table('information_schema.referential_constraints')
        ->where('constraint_schema', DB::getDatabaseName())
        ->where('constraint_name', $name)->value('DELETE_RULE');
    $indexes = Schema::getIndexes('tasks');

    try {
        $migration->down();
        expect($deleteRule('tasks_checklist_id_foreign'))->toBe('SET NULL');
        $weddingId = createPlanningWedding();
        $checklistId = createPlanningChecklist($weddingId);
        $taskId = createPlanningTask($weddingId, $checklistId);
        $migration->up();
        expect($deleteRule('tasks_checklist_id_foreign'))->toBe('CASCADE');
        expect($deleteRule('tasks_event_id_foreign'))->toBe('SET NULL');
        expect(planningColumn('tasks', 'checklist_id')->is_nullable)->toBe('YES');
        expect(Schema::getIndexes('tasks'))->toBe($indexes);
        $this->assertDatabaseHas('tasks', ['id' => $taskId, 'checklist_id' => $checklistId]);
        DB::table('checklists')->where('id', $checklistId)->delete();
        $this->assertDatabaseMissing('tasks', ['id' => $taskId]);
        $migration->down();
        expect($deleteRule('tasks_checklist_id_foreign'))->toBe('SET NULL');
        $this->assertDatabaseMissing('tasks', ['id' => $taskId]);
        $rollbackChecklist = createPlanningChecklist($weddingId);
        $rollbackTask = createPlanningTask($weddingId, $rollbackChecklist);
        DB::table('checklists')->where('id', $rollbackChecklist)->delete();
        $this->assertDatabaseHas('tasks', ['id' => $rollbackTask, 'checklist_id' => null]);
        DB::table('tasks')->where('wedding_id', $weddingId)->delete();
        DB::table('weddings')->where('id', $weddingId)->delete();
    } finally {
        $migration->up();
    }
});

test('preserves checklist data and task references through the forward rename and rollback', function () {
    $migration = require database_path('migrations/2026_10_03_142608_rename_name_to_title_on_checklists_table.php');

    /** MySQL DDL commits implicitly; isolate this migration check from RefreshDatabase's transaction. */
    DB::rollBack();
    $weddingId = createPlanningWedding();
    $checklistId = createPlanningChecklist($weddingId);
    $taskId = createPlanningTask($weddingId, $checklistId);

    try {
        $migration->down();

        expect(Schema::hasColumn('checklists', 'title'))->toBeFalse();
        $this->assertDatabaseHas('checklists', [
            'id' => $checklistId,
            'wedding_id' => $weddingId,
            'name' => 'Persiapan Akad',
            'description' => 'Daftar persiapan akad nikah.',
        ]);

        $migration->up();

        expect(Schema::hasColumn('checklists', 'name'))->toBeFalse();
        $this->assertDatabaseHas('checklists', [
            'id' => $checklistId,
            'wedding_id' => $weddingId,
            'title' => 'Persiapan Akad',
            'description' => 'Daftar persiapan akad nikah.',
        ]);
        $this->assertDatabaseHas('tasks', ['id' => $taskId, 'checklist_id' => $checklistId]);
    } finally {
        if (Schema::hasColumn('checklists', 'name')) {
            $migration->up();
        }

        DB::table('tasks')->where('id', $taskId)->delete();
        DB::table('checklists')->where('id', $checklistId)->delete();
        DB::table('weddings')->where('id', $weddingId)->delete();
        DB::beginTransaction();
    }
});
