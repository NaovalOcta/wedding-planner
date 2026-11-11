<?php

namespace App\Actions\Appointments;

use App\Concerns\AppointmentQueryRules;
use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ListAppointmentCards
{
    use AppointmentQueryRules;

    public function __construct(private SerializeAppointmentData $serialize, private BuildAppointmentReadQuery $read) {}

    /** @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function handle(User $user, Wedding $wedding, array $filters, ?CarbonImmutable $now = null): LengthAwarePaginator
    {
        $wedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('viewAny', [Appointment::class, $wedding]);
        $filters = $this->appointmentFilters($filters);
        $now ??= CarbonImmutable::now('Asia/Jakarta');
        $priorities = $this->read->handle($wedding, $now);
        $ranked = DB::query()->fromSub($priorities, 'r')->select('r.*')->selectRaw('ROW_NUMBER() OVER (PARTITION BY kind,unit_id ORDER BY priority ASC, CASE WHEN priority < 2 THEN effective_start END ASC, CASE WHEN priority = 2 THEN effective_start END DESC, recurrence_sequence ASC, id ASC) AS row_rank, COUNT(*) OVER (PARTITION BY kind,unit_id) AS surviving_count');
        $history = $filters['classification'] === 'history';
        $query = DB::query()->fromSub($ranked, 'cards')->select('cards.*')->where('row_rank', 1);
        if ($filters['status'] === 'all') {
            $query->where('priority', $history ? '=' : '<', 2);
        }
        $hasMatch = $filters['q'] !== '' || $filters['status'] !== 'all';
        if ($hasMatch) {
            $match = DB::query()->fromSub(clone $priorities, 'candidate')->selectRaw('1')
                ->whereColumn('candidate.kind', 'cards.kind')->whereColumn('candidate.unit_id', 'cards.unit_id');
            $this->matching($match, $filters, 'candidate');
            $query->whereExists($match);
            $representativeMatch = DB::query()->fromSub(clone $priorities, 'representative')->selectRaw('1')->whereColumn('representative.id', 'cards.id');
            $this->matching($representativeMatch, $filters, 'representative');
            $query->selectRaw('EXISTS ('.$representativeMatch->toSql().') AS representative_matches', $representativeMatch->getBindings());
        }
        if ($filters['sort'] !== 'default') {
            $column = ['title' => 'title', 'created_at' => 'created_at', 'appointment_date' => 'effective_start', 'duration' => 'duration'][$filters['sort']];
            $query->orderByRaw($column.' IS NULL')->orderBy($column, $filters['direction']);
        } elseif (! $history) {
            $query->orderBy('priority');
        }
        $query->orderBy('effective_start', $history ? 'desc' : 'asc');
        $result = $query->orderBy('kind')->orderBy('unit_id')->paginate((int) ($filters['per_page'] ?? 15), ['*'], 'page', (int) ($filters['page'] ?? 1))->appends(Arr::except($filters, ['page']));
        $appointments = Appointment::query()->where('wedding_id', $wedding->id)->whereIn('id', $result->getCollection()->pluck('id'))->with('weddingVendor')->get()->keyBy('id');
        $canManage = $user->can('update', $wedding);
        $result->setCollection($result->getCollection()->map(function (\stdClass $card) use ($appointments, $now, $canManage, $hasMatch): array {
            $appointment = $appointments->get($card->id);
            abort_if($appointment === null, 404);

            return ['key' => ($card->kind === 'standalone' ? 'appointment:' : 'group:').$card->unit_id, 'kind' => $card->kind, 'group_id' => $appointment->recurrence_group_id === null ? null : (string) $appointment->getRawOriginal('recurrence_group_id'),
                'classification' => $card->priority < 2 ? 'active' : 'history', 'match' => $hasMatch ? ['representative_matches' => (bool) $card->representative_matches] : null, 'surviving_count' => (int) $card->surviving_count, 'representative' => $this->serialize->handle($appointment, $now),
                'permissions' => ['update' => $canManage, 'cancel' => $canManage, 'delete' => $canManage]];
        }));

        return $result;
    }

    /** @return array<string, mixed> */
    public function detail(User $user, Wedding $wedding, Appointment|RecurrenceGroup $entity, ?CarbonImmutable $now = null): array
    {
        $wedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('view', $wedding);
        $now ??= CarbonImmutable::now('Asia/Jakarta');
        $canManage = $user->can('update', $wedding);
        if ($entity instanceof Appointment) {
            $appointment = $wedding->appointments()->with('weddingVendor')->findOrFail($entity->id);
            if ($appointment->recurrence_group_id !== null) {
                $group = $wedding->recurrenceGroups()->findOrFail($appointment->recurrence_group_id);
                abort_if($group->appointments()->where('wedding_id', '!=', $wedding->id)->exists(), 404);
            }

            return [...$this->serialize->handle($appointment, $now), 'permissions' => ['update' => $canManage, 'cancel' => $canManage, 'delete' => $canManage, 'delete_individual' => $canManage && $appointment->recurrence_group_id === null, 'delete_group' => $canManage && $appointment->recurrence_group_id !== null]];
        }
        $group = $wedding->recurrenceGroups()->findOrFail($entity->id);
        abort_if($group->appointments()->where('wedding_id', '!=', $wedding->id)->exists(), 404);
        $children = $group->appointments()->where('wedding_id', $wedding->id)->orderBy('appointment_date')->orderBy('start_time')->orderBy('recurrence_sequence')->orderBy('id')->with('weddingVendor')->get();

        return ['id' => (string) $group->getRawOriginal('id'), 'kind' => 'recurring', 'anchor_date' => $group->anchor_date->format('Y-m-d'), 'recurrence_interval' => $group->recurrence_interval, 'recurrence_unit' => $group->recurrence_unit->value, 'requested_count' => $group->recurrence_count, 'surviving_count' => $children->count(),
            'occurrences' => $children->map(fn (Appointment $child): array => [...$this->serialize->handle($child, $now), 'permissions' => ['update' => $canManage, 'cancel' => $canManage, 'delete' => $canManage, 'delete_individual' => false, 'delete_group' => $canManage]])->all(), 'permissions' => ['delete' => $canManage]];
    }

    /** @param array<string, mixed> $filters */
    private function matching(Builder $query, array $filters, string $alias): void
    {
        if ($filters['q'] !== '') {
            $literal = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']).'%';
            $query->where(function (Builder $search) use ($literal, $alias): void {
                foreach (['title', 'description', 'location'] as $column) {
                    $search->orWhereRaw('LOWER('.$alias.'.'.$column.") LIKE LOWER(?) ESCAPE '!'", [$literal]);
                }
            });
        }
        if ($filters['status'] !== 'all') {
            $query->where($alias.'.effective_status', $filters['status']);
        }
    }
}
