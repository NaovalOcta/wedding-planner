<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Explicit reviewed per-row provenance; never inferred from the environment.
     * @var array<int, array<string, mixed>>
     */
    public array $legacyMappings = [];

    public function up(): void
    {
        DB::transaction(function (): void {
            $rows = DB::table('appointments')->orderBy('id')->lockForUpdate()->get();
            $updates = [];
            $periods = [];
            foreach ($rows as $row) {
                $mapping = $this->legacyMappings[$row->id] ?? null;
                if ($mapping === null || ! in_array(($mapping['source_timezone'] ?? null), ['UTC', 'Asia/Jakarta'], true)
                    || ($mapping['source_status'] ?? null) !== $row->status || ! is_bool($mapping['is_cancelled'] ?? null)
                    || ! in_array($row->status, ['upcoming', 'ongoing', 'completed', 'cancelled'], true)
                    || $mapping['is_cancelled'] !== ($row->status === 'cancelled')
                    || $row->recurrence_enabled || $row->reminder_enabled
                    || $row->recurrence_interval !== null || $row->recurrence_unit !== null || ! in_array($row->recurrence_count, [null, 0], true)
                    || $row->reminder_offset !== null || $row->reminder_unit !== null
                    || $row->duration === null || $row->duration < 1 || $row->duration > 1440) {
                    throw new LogicException('Legacy Appointment requires an explicit validated mapping; conversion refused.');
                }
                $start = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $row->start_at, $mapping['source_timezone'])->setTimezone('Asia/Jakarta');
                if ($start->format('Y') < '1000' || $start->format('Y') > '9999') {
                    throw new LogicException('Unrepresentable Appointment date.');
                }
                $update = ['appointment_date' => $start->format('Y-m-d'), 'start_time' => $start->format('H:i:s'), 'is_cancelled' => (int) $mapping['is_cancelled'], 'reminder_preset' => 'none', 'recurrence_group_id' => null, 'recurrence_sequence' => null];
                foreach ($update as $key => $value) {
                    if ($row->$key !== null && (string) $row->$key !== (string) $value) {
                        throw new LogicException('Existing target differs from approved legacy mapping.');
                    }
                }
                if ($row->wedding_vendor_id !== null && ! DB::table('wedding_vendors')->where('id', $row->wedding_vendor_id)->where('wedding_id', $row->wedding_id)->exists()) {
                    throw new LogicException('Appointment Vendor integrity cannot be verified.');
                }
                $end = $start->addMinutes($row->duration);
                if (! $mapping['is_cancelled']) {
                    foreach ($periods[$row->wedding_id] ?? [] as $period) {
                        if ($start < $period[1] && $period[0] < $end) {
                            throw new LogicException('Existing Appointment schedules overlap; remediation required.');
                        }
                    }
                    $periods[$row->wedding_id][] = [$start, $end];
                }
                $updates[$row->id] = $update;
            }
            foreach ($updates as $id => $update) {
                DB::table('appointments')->where('id', $id)->update($update);
            }
        });
    }

    public function down(): void
    {
        if (DB::table('appointments')->exists()) {
            throw new LogicException('Converted Appointment data requires forward recovery.');
        }
    }
};
