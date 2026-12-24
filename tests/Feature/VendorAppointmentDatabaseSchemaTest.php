<?php

use App\Models\BudgetCategory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function createVendorAppointmentWedding(): int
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

function createWeddingVendor(int $weddingId): int
{
    return (int) DB::table('wedding_vendors')->insertGetId([
        'wedding_id' => $weddingId,
        'budget_category_id' => BudgetCategory::factory()->create()->id,
        'vendor_name' => 'Cita Rasa Catering',
        'contact_person' => 'Tasya Putri',
        'phone_number' => '08123456789',
        'email' => 'tasya@example.test',
        'agreed_price' => 25000000,
        'booking_status' => 'booked',
        'payment_status' => 'unpaid',
    ]);
}

function createAppointment(int $weddingId, ?int $weddingVendorId = null): int
{
    return (int) DB::table('appointments')->insertGetId([
        'wedding_id' => $weddingId,
        'wedding_vendor_id' => $weddingVendorId,
        'title' => 'Catering tasting',
        'appointment_date' => '2027-05-01',
        'start_time' => '10:00:00',
        'duration' => 90,
        'location' => 'Cita Rasa Kitchen',
    ]);
}

function vendorAppointmentColumn(string $table, string $column): object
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

test('runs vendor and appointment migrations in dependency order', function () {
    $migrations = [
        '2026_09_11_025417_create_weddings_table',
        '2026_09_11_133941_create_wedding_vendors_table',
        '2026_09_11_133942_create_appointments_table',
    ];

    $executedMigrations = DB::table('migrations')
        ->whereIn('migration', $migrations)
        ->orderBy('id')
        ->pluck('migration')
        ->all();

    expect($executedMigrations)->toBe($migrations);
    expect(Schema::hasTable('wedding_vendors'))->toBeTrue();
    expect(Schema::hasTable('appointments'))->toBeTrue();
});

test('creates the approved vendor and appointment column types and nullability', function () {
    $expectedColumns = [
        'wedding_vendors' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'marketplace_vendor_reference' => ['varchar', 'varchar(255)', 'YES', ''],
            'budget_category_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'priority' => ['varchar', 'varchar(255)', 'NO', ''],
            'vendor_name' => ['varchar', 'varchar(255)', 'NO', ''],
            'contact_person' => ['varchar', 'varchar(255)', 'YES', ''],
            'phone_number' => ['varchar', 'varchar(255)', 'YES', ''],
            'email' => ['varchar', 'varchar(255)', 'YES', ''],
            'agreed_price' => ['decimal', 'decimal(15,0)', 'YES', ''],
            'booking_status' => ['varchar', 'varchar(255)', 'NO', ''],
            'payment_status' => ['varchar', 'varchar(255)', 'NO', ''],
            'notes' => ['text', 'text', 'YES', ''],
            'created_at' => ['timestamp', 'timestamp', 'YES', ''],
            'updated_at' => ['timestamp', 'timestamp', 'YES', ''],
        ],
        'appointments' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'wedding_vendor_id' => ['bigint', 'bigint unsigned', 'YES', ''],
            'title' => ['varchar', 'varchar(255)', 'NO', ''],
            'description' => ['text', 'text', 'YES', ''],
            'duration' => ['int', 'int unsigned', 'YES', ''],
            'location' => ['varchar', 'varchar(255)', 'NO', ''],
            'appointment_date' => ['date', 'date', 'NO', ''],
            'start_time' => ['time', 'time', 'YES', ''],
            'recurrence_group_id' => ['bigint', 'bigint unsigned', 'YES', ''],
            'recurrence_sequence' => ['int', 'int unsigned', 'YES', ''],
            'reminder_preset' => ['varchar', 'varchar(40)', 'NO', ''],
            'is_cancelled' => ['tinyint', 'tinyint(1)', 'NO', ''],
            'created_at' => ['timestamp', 'timestamp', 'YES', ''],
            'updated_at' => ['timestamp', 'timestamp', 'YES', ''],
        ],
    ];

    foreach ($expectedColumns as $table => $columns) {
        foreach ($columns as $column => [$dataType, $columnType, $nullable, $extra]) {
            $actual = vendorAppointmentColumn($table, $column);

            expect($actual->data_type)->toBe($dataType);
            expect($actual->column_type)->toBe($columnType);
            expect($actual->is_nullable)->toBe($nullable);
            expect($actual->column_default)->toBe($table === 'wedding_vendors' ? (['booking_status' => 'not_booked', 'priority' => 'low', 'payment_status' => 'unpaid'][$column] ?? null) : (['reminder_preset' => 'none', 'is_cancelled' => '0'][$column] ?? null));
            expect($actual->extra)->toBe($extra);
        }
    }
});

test('creates approved vendor and appointment primary keys, foreign keys, and referential actions', function () {
    $primaryKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['wedding_vendors', 'appointments'])
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('table_name')
        ->get()
        ->mapWithKeys(fn (object $key): array => [$key->table_name => $key->column_name])
        ->all();
    $foreignKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name, CONSTRAINT_NAME as constraint_name, REFERENCED_TABLE_NAME as referenced_table_name, REFERENCED_COLUMN_NAME as referenced_column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['wedding_vendors', 'appointments'])
        ->whereNotNull('referenced_table_name')
        ->orderBy('table_name')
        ->orderBy('column_name')
        ->get();
    $deleteRules = DB::table('information_schema.referential_constraints')
        ->selectRaw('CONSTRAINT_NAME as constraint_name, DELETE_RULE as delete_rule')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['wedding_vendors', 'appointments'])
        ->pluck('delete_rule', 'constraint_name');
    $indexes = DB::table('information_schema.statistics')
        ->selectRaw('TABLE_NAME as table_name, INDEX_NAME as index_name, COLUMN_NAME as column_name')
        ->where('table_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['wedding_vendors', 'appointments'])
        ->where('index_name', '!=', 'PRIMARY')
        ->orderBy('table_name')
        ->orderBy('index_name')
        ->orderBy('seq_in_index')
        ->get()
        ->map(fn (object $index): array => [$index->table_name, $index->column_name])
        ->all();

    expect($primaryKeys)->toBe([
        'appointments' => 'id',
        'wedding_vendors' => 'id',
    ]);
    expect($foreignKeys->map(fn (object $key): array => [
        $key->table_name,
        $key->column_name,
        $key->referenced_table_name,
        $key->referenced_column_name,
        $deleteRules->get($key->constraint_name),
    ])->all())->toBe([
        ['appointments', 'recurrence_group_id', 'recurrence_groups', 'id', 'RESTRICT'],
        ['appointments', 'wedding_id', 'weddings', 'id', 'RESTRICT'],
        ['appointments', 'wedding_vendor_id', 'wedding_vendors', 'id', 'RESTRICT'],
        ['wedding_vendors', 'budget_category_id', 'budget_categories', 'id', 'RESTRICT'],
        ['wedding_vendors', 'budget_id', 'budgets', 'id', 'RESTRICT'],
        ['wedding_vendors', 'wedding_id', 'weddings', 'id', 'RESTRICT'],
    ]);
    expect($indexes)->toBe([
        ['appointments', 'recurrence_group_id'],
        ['appointments', 'recurrence_sequence'],
        ['appointments', 'wedding_id'],
        ['appointments', 'appointment_date'],
        ['appointments', 'start_time'],
        ['appointments', 'id'],
        ['appointments', 'wedding_vendor_id'],
        ['wedding_vendors', 'budget_category_id'],
        ['wedding_vendors', 'budget_id'],
        ['wedding_vendors', 'wedding_id'],
        ['wedding_vendors', 'created_at'],
        ['wedding_vendors', 'id'],
    ]);
});

test('rejects invalid vendor and appointment foreign keys and missing required values', function () {
    $weddingId = createVendorAppointmentWedding();
    $weddingVendorId = createWeddingVendor($weddingId);

    expect(fn () => DB::table('wedding_vendors')->insert([
        'wedding_id' => 999999,
        'budget_category_id' => BudgetCategory::factory()->create()->id,
        'vendor_name' => 'Cita Rasa Catering',
        'contact_person' => 'Tasya Putri',
        'phone_number' => '08123456789',
        'email' => 'tasya@example.test',
        'agreed_price' => 25000000,
        'booking_status' => 'booked',
        'payment_status' => 'unpaid',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('appointments')->insert([
        'wedding_id' => 999999,
        'title' => 'Catering tasting',
        'appointment_date' => '2027-05-01',
        'start_time' => '10:00:00',
        'duration' => 90,
        'location' => 'Cita Rasa Kitchen',
    ]))->toThrow(QueryException::class);
    expect(fn () => createAppointment($weddingId, 999999))->toThrow(QueryException::class);
    expect(fn () => DB::table('wedding_vendors')->insert([
        'wedding_id' => $weddingId,
        'vendor_name' => 'Cita Rasa Catering',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('appointments')->insert([
        'wedding_id' => $weddingId,
        'wedding_vendor_id' => $weddingVendorId,
        'title' => 'Catering tasting',
        'start_time' => '10:00:00',
        'duration' => 90,
        'location' => 'Cita Rasa Kitchen',
    ]))->toThrow(QueryException::class);
});

test('allows nullable vendor and appointment fields to be empty', function () {
    $weddingId = createVendorAppointmentWedding();
    $weddingVendorId = createWeddingVendor($weddingId);
    $appointmentId = createAppointment($weddingId);

    $this->assertDatabaseHas('wedding_vendors', [
        'id' => $weddingVendorId,
        'marketplace_vendor_reference' => null,
        'notes' => null,
    ]);
    $this->assertDatabaseHas('appointments', [
        'id' => $appointmentId,
        'wedding_vendor_id' => null,
        'description' => null,
        'recurrence_group_id' => null,
        'recurrence_sequence' => null,
        'reminder_preset' => 'none',
        'is_cancelled' => false,
    ]);
});

test('rejects bare deletion of referenced weddings and vendors', function () {
    $weddingId = createVendorAppointmentWedding();
    $weddingVendorId = createWeddingVendor($weddingId);
    $appointmentId = createAppointment($weddingId, $weddingVendorId);

    expect(fn () => DB::table('weddings')->where('id', $weddingId)->delete())->toThrow(QueryException::class);

    expect(fn () => DB::table('wedding_vendors')->where('id', $weddingVendorId)->delete())->toThrow(QueryException::class);

    $this->assertDatabaseHas('appointments', [
        'id' => $appointmentId,
        'wedding_vendor_id' => $weddingVendorId,
    ]);
});

test('does not add unapproved vendor or appointment columns', function () {
    $expectedColumns = [
        'wedding_vendors' => ['id', 'wedding_id', 'marketplace_vendor_reference', 'vendor_name', 'contact_person', 'phone_number', 'email', 'agreed_price', 'booking_status', 'payment_status', 'notes', 'created_at', 'updated_at', 'budget_category_id', 'priority', 'budget_id', 'financial_sync_state'],
        'appointments' => ['id', 'wedding_id', 'wedding_vendor_id', 'title', 'description', 'duration', 'location', 'created_at', 'updated_at', 'appointment_date', 'start_time', 'recurrence_group_id', 'recurrence_sequence', 'reminder_preset', 'is_cancelled'],
    ];

    foreach ($expectedColumns as $table => $columns) {
        $actualColumns = DB::table('information_schema.columns')
            ->selectRaw('COLUMN_NAME as column_name')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->orderBy('ordinal_position')
            ->pluck('column_name')
            ->all();

        expect($actualColumns)->toEqualCanonicalizing($columns);
    }
});
