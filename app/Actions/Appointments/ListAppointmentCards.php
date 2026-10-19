<?php

namespace App\Actions\Appointments;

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
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ListAppointmentCards
{
    public function __construct(private SerializeAppointmentData $serialize) {}

    /** @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function handle(User $user, Wedding $wedding, array $filters): LengthAwarePaginator
    {
        $wedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('viewAny', [Appointment::class, $wedding]);
        $filters = Validator::make($filters, ['classification' => ['sometimes', Rule::in(['active', 'history'])], 'page' => ['sometimes', 'integer', 'between:1,1000000'], 'per_page' => ['sometimes', 'integer', Rule::in([15, 30, 50, 100])]])->validate();
        $now = CarbonImmutable::now('Asia/Jakarta');
        $instantDate = $now->format('Y-m-d');
        $instantTime = $now->format('H:i:s.u');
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
        $priorities = DB::query()->fromSub($periods, 'p')->select('p.*')->selectRaw('CASE WHEN is_cancelled = 0 AND effective_end > (TO_DAYS(?) * 86400 + TIME_TO_SEC(?)) THEN CASE WHEN effective_start <= (TO_DAYS(?) * 86400 + TIME_TO_SEC(?)) THEN 0 ELSE 1 END ELSE 2 END AS priority', [$instantDate, $instantTime, $instantDate, $instantTime]);
        $ranked = DB::query()->fromSub($priorities, 'r')->select('r.*')->selectRaw('ROW_NUMBER() OVER (PARTITION BY kind,unit_id ORDER BY priority ASC, CASE WHEN priority < 2 THEN effective_start END ASC, CASE WHEN priority = 2 THEN effective_start END DESC, recurrence_sequence ASC, id ASC) AS row_rank, COUNT(*) OVER (PARTITION BY kind,unit_id) AS surviving_count');
        $history = ($filters['classification'] ?? 'active') === 'history';
        $query = DB::query()->fromSub($ranked, 'cards')->where('row_rank', 1)->where('priority', $history ? '=' : '<', 2);
        if ($history) {
            $query->orderByDesc('effective_start');
        } else {
            $query->orderBy('priority')->orderBy('effective_start');
        }
        $result = $query->orderBy('kind')->orderBy('unit_id')->paginate((int) ($filters['per_page'] ?? 15), ['*'], 'page', (int) ($filters['page'] ?? 1))->appends(Arr::except($filters, ['page']));
        $appointments = Appointment::query()->where('wedding_id', $wedding->id)->whereIn('id', $result->getCollection()->pluck('id'))->with('weddingVendor')->get()->keyBy('id');
        $canManage = $user->can('update', $wedding);
        $result->setCollection($result->getCollection()->map(function (\stdClass $card) use ($appointments, $now, $canManage, $history): array {
            $appointment = $appointments->get($card->id);
            abort_if($appointment === null, 404);

            return ['key' => ($card->kind === 'standalone' ? 'appointment:' : 'group:').$card->unit_id, 'kind' => $card->kind, 'group_id' => $appointment->recurrence_group_id,
                'classification' => $history ? 'history' : 'active', 'surviving_count' => (int) $card->surviving_count, 'representative' => $this->serialize->handle($appointment, $now),
                'permissions' => ['update' => $canManage, 'cancel' => $canManage, 'delete' => $canManage]];
        }));

        return $result;
    }

    /** @return array<string, mixed> */
    public function detail(User $user, Wedding $wedding, Appointment|RecurrenceGroup $entity): array
    {
        $wedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('view', $wedding);
        $now = CarbonImmutable::now('Asia/Jakarta');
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

        return ['id' => $group->id, 'kind' => 'recurring', 'anchor_date' => $group->anchor_date->format('Y-m-d'), 'recurrence_interval' => $group->recurrence_interval, 'recurrence_unit' => $group->recurrence_unit->value, 'requested_count' => $group->recurrence_count, 'surviving_count' => $children->count(),
            'occurrences' => $children->map(fn (Appointment $child): array => $this->serialize->handle($child,$now))->all(), 'permissions' => ['delete' => $canManage]];
    }
}
