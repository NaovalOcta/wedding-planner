<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One Wedding-scoped query contract shared by the internal listing and exports.
 *
 * Applies the authorized search, state filter and allowlisted sorting with a
 * deterministic identifier tie-breaker. Never loads rows outside the requested
 * page or scope; the caller decides pagination.
 */
class BuildWeddingGuestQuery
{
    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Guest>
     */
    public function handle(Wedding $wedding, array $filters, bool $owner): Builder
    {
        $query = Guest::query()->where('guests.wedding_id', $wedding->id)->select('guests.*');

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function (Builder $inner) use ($escaped, $owner): void {
                $inner->where('guests.name', 'like', '%'.$escaped.'%');
                if ($owner) {
                    $inner->orWhere('guests.phone_normalized', 'like', '%'.$escaped.'%')
                        ->orWhere('guests.phone_number', 'like', '%'.$escaped.'%');
                }
            });
        }

        $state = $filters['state'] ?? null;
        if ($state !== null) {
            $this->applyStateFilter($query, $state);
        }

        $sort = $filters['sort'] ?? 'id';
        $direction = ($filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $column = match ($sort) {
            'name' => 'guests.name',
            'created_at' => 'guests.created_at',
            default => 'guests.id',
        };
        $query->orderBy($column, $direction)->orderBy('guests.id', $direction);

        return $query;
    }

    /**
     * Global Wedding statistics. Attendance uses the same structural predicate as
     * the confirmed-occupancy calculation, but as a read-only aggregate. Reserved
     * occupancy reuses the same reservation predicate as reconfirmation admission.
     *
     * @return array<string, mixed>
     */
    public function statistics(Wedding $wedding): array
    {
        $row = $this->statisticsQuery($wedding)
            ->selectRaw('COALESCE(SUM(CASE WHEN ('.$this->reservedCondition().') THEN guests.reconfirmation_reserved_pax ELSE 0 END), 0) AS reserved_pax', [now('UTC')])
            ->first();

        $relationshipRows = Guest::query()->where('wedding_id', $wedding->id)
            ->whereNull('removed_at')
            ->selectRaw("CASE WHEN relationship IS NULL OR relationship NOT IN ('family','friend','coworker','relative','acquaintance','other') THEN 'other' ELSE relationship END AS relationship_bucket, COUNT(*) AS total")
            ->groupBy('relationship_bucket')
            ->pluck('total', 'relationship_bucket')
            ->map(fn ($total): int => (int) $total)
            ->all();

        return [
            'registered_groups' => (int) $row->registered_groups,
            'attending_groups' => (int) $row->attending_groups,
            'declining_groups' => (int) $row->declining_groups,
            'without_rsvp' => (int) $row->without_rsvp,
            'removed_groups' => (int) $row->removed_groups,
            'pending_reconfirmation' => (int) $row->pending_reconfirmation,
            'attending_people' => (int) $row->attending_people,
            'reserved_pax' => (int) $row->reserved_pax,
            'relationship_counts' => $relationshipRows,
        ];
    }

    /** @return array<string, int> */
    public function dashboardStatistics(Wedding $wedding): array
    {
        $row = $this->statisticsQuery($wedding)->selectRaw(
            'COALESCE(SUM(CASE WHEN guests.removed_at IS NULL AND guests.requires_reconfirmation = 0 AND rsvps.id IS NOT NULL THEN CASE WHEN '.$this->activeCondition().' THEN 0 ELSE 1 END ELSE 0 END), 0) AS review_groups'
        )->first();

        return [
            'registered_groups' => (int) $row->registered_groups,
            'removed_groups' => (int) $row->removed_groups,
            'attending_groups' => (int) $row->attending_groups,
            'declining_groups' => (int) $row->declining_groups,
            'without_rsvp' => (int) $row->without_rsvp,
            'pending_reconfirmation' => (int) $row->pending_reconfirmation,
            'attending_people' => (int) $row->attending_people,
            'review_groups' => (int) $row->review_groups,
        ];
    }

    /** @return Builder<Guest> */
    private function statisticsQuery(Wedding $wedding): Builder
    {
        return Guest::query()->where('guests.wedding_id', $wedding->id)
            ->leftJoin('rsvps', 'rsvps.guest_id', '=', 'guests.id')
            ->selectRaw(
                'COUNT(*) AS registered_groups, '.
                'COALESCE(SUM(CASE WHEN ('.$this->activeCondition()." AND rsvps.attendance_status = 'hadir') THEN 1 ELSE 0 END), 0) AS attending_groups, ".
                'COALESCE(SUM(CASE WHEN ('.$this->activeCondition()." AND rsvps.attendance_status = 'tidak_hadir') THEN 1 ELSE 0 END), 0) AS declining_groups, ".
                'COALESCE(SUM(CASE WHEN guests.removed_at IS NULL AND guests.requires_reconfirmation = 0 AND rsvps.id IS NULL THEN 1 ELSE 0 END), 0) AS without_rsvp, '.
                'COALESCE(SUM(CASE WHEN guests.removed_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS removed_groups, '.
                'COALESCE(SUM(CASE WHEN guests.removed_at IS NULL AND guests.requires_reconfirmation = 1 THEN 1 ELSE 0 END), 0) AS pending_reconfirmation, '.
                'COALESCE(SUM(CASE WHEN ('.$this->activeCondition()." AND rsvps.attendance_status = 'hadir') THEN rsvps.pax_confirmed ELSE 0 END), 0) AS attending_people"
            );
    }

    private function escapeLike(string $value): string
    {
        // MySQL LIKE uses backslash as the default escape character; explicit ESCAPE would be needed off MySQL (tests target MySQL only).
        return strtr($value, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
    }

    /**
     * @param  Builder<Guest>  $query
     */
    private function applyStateFilter(Builder $query, string $state): void
    {
        switch ($state) {
            case 'removed':
                $query->whereNotNull('guests.removed_at');
                break;
            case 'pending':
                $query->whereNull('guests.removed_at')->where('guests.requires_reconfirmation', true);
                break;
            case 'without_rsvp':
                $query->whereNull('guests.removed_at')->where('guests.requires_reconfirmation', false)
                    ->whereNotExists(function ($sub): void {
                        $sub->select(DB::raw(1))->from('rsvps')->whereColumn('rsvps.guest_id', 'guests.id');
                    });
                break;
            case 'active':
                $this->requireActiveJoin($query);
                break;
            case 'hadir':
            case 'tidak_hadir':
                $this->requireActiveJoin($query)->where('rsvps.attendance_status', $state);
                break;
        }
    }

    /**
     * @param  Builder<Guest>  $query
     * @return Builder<Guest>
     */
    private function requireActiveJoin(Builder $query): Builder
    {
        return $query->join('rsvps', 'rsvps.guest_id', '=', 'guests.id')
            ->whereRaw($this->activeCondition());
    }

    private function activeCondition(): string
    {
        return "(guests.removed_at IS NULL AND guests.requires_reconfirmation = 0 AND guests.phone_normalized IS NOT NULL AND guests.phone_verified_at IS NOT NULL
            AND rsvps.confirmed_at IS NOT NULL AND rsvps.change_count IN (0, 1)
            AND rsvps.attendance_status IN ('hadir', 'tidak_hadir') AND rsvps.pax_confirmed IS NOT NULL
            AND ((rsvps.attendance_status = 'hadir' AND rsvps.pax_confirmed BETWEEN 1 AND 5) OR (rsvps.attendance_status = 'tidak_hadir' AND rsvps.pax_confirmed = 0)))";
    }

    private function reservedCondition(): string
    {
        return 'guests.removed_at IS NULL AND guests.requires_reconfirmation = 1 AND guests.reconfirmation_consumed_at IS NULL
            AND guests.reconfirmation_issued_at IS NOT NULL AND guests.reconfirmation_expires_at IS NOT NULL
            AND guests.reconfirmation_expires_at > ?
            AND guests.phone_normalized IS NOT NULL AND guests.phone_verified_at IS NOT NULL
            AND guests.reconfirmation_reserved_pax BETWEEN 1 AND 5';
    }
}
