<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<int, array<string, mixed>> */
    public array $legacyMappings = [];

    public function up(): void
    {
        if (! Schema::hasColumn('appointments', 'start_at')) {
            throw new LogicException('Appointment contraction already or partially applied; inspect schema and ledger before recovery.');
        }
        $backfill = require __DIR__.'/2026_10_18_103807_backfill_appointment_schedule_fields.php';
        $backfill->legacyMappings = $this->legacyMappings;
        $backfill->up();
        if (DB::table('appointments')->whereNull('appointment_date')->orWhereNull('reminder_preset')->orWhereNull('is_cancelled')->exists()) {
            throw new LogicException('Appointment backfill is incomplete.');
        }
        DB::statement("ALTER TABLE appointments MODIFY appointment_date DATE NOT NULL, MODIFY reminder_preset VARCHAR(40) NOT NULL DEFAULT 'none', MODIFY is_cancelled BOOLEAN NOT NULL DEFAULT 0");
        // TiDB cannot modify a column and index it in the same ALTER TABLE statement.
        DB::statement('ALTER TABLE appointments ADD UNIQUE KEY appointments_group_sequence_unique (recurrence_group_id, recurrence_sequence), ADD KEY appointments_wedding_schedule_index (wedding_id, appointment_date, start_time, id)');
        // MySQL drops the foreign key's implicit index as soon as the composite one covers it; TiDB keeps it.
        $dropOldIndex = Schema::hasIndex('appointments', 'appointments_wedding_id_foreign') ? 'DROP INDEX appointments_wedding_id_foreign, ' : '';
        DB::statement('ALTER TABLE appointments '.$dropOldIndex.'DROP start_at, DROP status, DROP recurrence_enabled, DROP recurrence_interval, DROP recurrence_unit, DROP recurrence_count, DROP reminder_enabled, DROP reminder_offset, DROP reminder_unit');
    }

    public function down(): void
    {
        if (DB::table('appointments')->exists()) {
            throw new LogicException('Populated Appointment target cannot be reversed losslessly.');
        }
        // TiDB still has this index; MySQL dropped it when the composite one took over.
        $addGroupIndex = Schema::hasIndex('appointments', 'appointments_recurrence_group_id_foreign') ? '' : 'ADD KEY appointments_recurrence_group_id_foreign (recurrence_group_id), ';
        DB::statement('ALTER TABLE appointments ADD start_at DATETIME NOT NULL, ADD status VARCHAR(255) NOT NULL, ADD recurrence_enabled BOOLEAN NOT NULL, ADD recurrence_interval INT NULL, ADD recurrence_unit VARCHAR(255) NULL, ADD recurrence_count INT NULL, ADD reminder_enabled BOOLEAN NOT NULL, ADD reminder_offset INT NULL, ADD reminder_unit VARCHAR(255) NULL, '.$addGroupIndex.'ADD KEY appointments_wedding_id_foreign (wedding_id)');
        DB::statement('ALTER TABLE appointments DROP INDEX appointments_group_sequence_unique, DROP INDEX appointments_wedding_schedule_index');
        DB::statement('ALTER TABLE appointments MODIFY appointment_date DATE NULL, MODIFY reminder_preset VARCHAR(40) NULL, MODIFY is_cancelled BOOLEAN NULL');
    }
};
