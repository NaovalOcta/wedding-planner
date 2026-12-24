<?php

namespace App\Actions\Appointments;

use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class BuildAppointmentReadQuery
{
    public function rankRepresentatives(Builder $query): Builder
    {
        return DB::query()->fromSub($query, 'r')->select('r.*')->selectRaw('ROW_NUMBER() OVER (PARTITION BY kind,unit_id ORDER BY priority ASC, CASE WHEN priority < 2 THEN effective_start END ASC, CASE WHEN priority = 2 THEN effective_start END DESC, recurrence_sequence ASC, id ASC) AS row_rank, COUNT(*) OVER (PARTITION BY kind,unit_id) AS surviving_count');
    }

    public function handle(Wedding $wedding, CarbonImmutable $now): Builder
    {
        $periods = DB::table('appointments as a')->where('a.wedding_id', $wedding->id)
            ->where(function (Builder $query): void {
                $query->where(fn (Builder $q) => $q->whereNull('a.recurrence_group_id')->whereNull('a.recurrence_sequence'))
                    ->orWhereExists(function (Builder $groups): void {
                        $groups->selectRaw('1')->from('recurrence_groups as g')->whereColumn('g.id', 'a.recurrence_group_id')->whereColumn('g.wedding_id', 'a.wedding_id')
                            ->whereBetween('a.recurrence_sequence', [1, 30])->whereColumn('a.recurrence_sequence', '<=', 'g.recurrence_count')
                            ->whereNotExists(fn (Builder $foreign) => $foreign->selectRaw('1')->from('appointments as f')->whereColumn('f.recurrence_group_id', 'g.id')->whereColumn('f.wedding_id', '!=', 'g.wedding_id'));
                    });
            })
            ->select('a.*')->selectRaw('TO_DAYS(appointment_date) * 86400 + COALESCE(TIME_TO_SEC(start_time), 0) AS effective_start')
            ->selectRaw('CASE WHEN start_time IS NULL OR duration IS NULL THEN (TO_DAYS(appointment_date) + 1) * 86400 ELSE TO_DAYS(appointment_date) * 86400 + TIME_TO_SEC(start_time) + duration * 60 END AS effective_end')
            ->selectRaw("CASE WHEN recurrence_group_id IS NULL THEN 'standalone' ELSE 'recurring' END AS kind, COALESCE(recurrence_group_id,id) AS unit_id");
        $date = $now->format('Y-m-d');
        $time = $now->format('H:i:s.u');
        $priorities = DB::query()->fromSub($periods, 'p')->select('p.*')
            ->selectRaw('CASE WHEN is_cancelled = 0 AND effective_end > (TO_DAYS(?) * 86400 + TIME_TO_SEC(?)) THEN CASE WHEN effective_start <= (TO_DAYS(?) * 86400 + TIME_TO_SEC(?)) THEN 0 ELSE 1 END ELSE 2 END AS priority', [$date, $time, $date, $time]);

        return DB::query()->fromSub($priorities, 'eligible')->select('eligible.*')
            ->selectRaw("CASE WHEN is_cancelled = 1 THEN 'cancelled' WHEN priority = 0 THEN 'ongoing' WHEN priority = 1 THEN 'upcoming' ELSE 'completed' END AS effective_status");
    }
}
