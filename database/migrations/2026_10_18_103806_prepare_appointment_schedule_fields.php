<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['appointment_date', 'start_time', 'recurrence_group_id', 'recurrence_sequence', 'reminder_preset', 'is_cancelled'] as $column) {
            if (Schema::hasColumn('appointments', $column)) {
                throw new LogicException('Appointment expansion already or partially applied; inspect shape and migration ledger before recovery.');
            }
        }
        if (! Schema::hasColumn('appointments', 'start_at')) {
            throw new LogicException('Expected legacy Appointment schema is missing.');
        }
        DB::statement('ALTER TABLE appointments ADD appointment_date DATE NULL, ADD start_time TIME(0) NULL, ADD recurrence_group_id BIGINT UNSIGNED NULL, ADD recurrence_sequence INT UNSIGNED NULL, ADD reminder_preset VARCHAR(40) NULL, ADD is_cancelled BOOLEAN NULL, MODIFY duration INT UNSIGNED NULL');
        // TiDB cannot reference a column that the same ALTER TABLE statement adds.
        DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_recurrence_group_id_foreign FOREIGN KEY (recurrence_group_id) REFERENCES recurrence_groups(id) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        if (DB::table('appointments')->exists()) {
            throw new LogicException('Populated Appointment schedule cannot be rolled back.');
        }
        DB::statement('ALTER TABLE appointments DROP FOREIGN KEY appointments_recurrence_group_id_foreign');
        DB::statement('ALTER TABLE appointments DROP appointment_date, DROP start_time, DROP recurrence_group_id, DROP recurrence_sequence, DROP reminder_preset, DROP is_cancelled, MODIFY duration INT UNSIGNED NOT NULL');
    }
};
