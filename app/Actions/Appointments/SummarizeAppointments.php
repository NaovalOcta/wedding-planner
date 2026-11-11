<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SummarizeAppointments
{
    public function __construct(private BuildAppointmentReadQuery $read, private SerializeAppointmentData $serialize) {}

    /** @return array<string, mixed> */
    public function handle(User $user, Wedding $wedding, CarbonImmutable $now): array
    {
        Gate::forUser($user)->authorize('viewAny', [Appointment::class, $wedding]);
        $base = $this->read->handle($wedding, $now);
        $aggregate = DB::query()->fromSub(clone $base, 'summary')->selectRaw('COUNT(*) AS total');
        foreach (['upcoming', 'ongoing', 'completed', 'cancelled'] as $status) {
            $aggregate->selectRaw('COALESCE(SUM(effective_status = ?), 0) AS '.$status, [$status]);
        }
        $statistics = array_map('intval', (array) $aggregate->first());
        $ids = DB::query()->fromSub(clone $base, 'nearest')->where('effective_status', 'upcoming')->orderBy('effective_start')->orderBy('recurrence_sequence')->orderBy('id')->limit(5)->pluck('id');
        $models = Appointment::query()->where('wedding_id', $wedding->id)->whereIn('id', $ids)->with('weddingVendor')->get()->keyBy('id');
        $canManage = $user->can('update', $wedding);

        return ['statistics' => $statistics, 'assessedAt' => $now->toIso8601String(),
            'nearestAppointments' => $ids->map(function (mixed $id) use ($models, $now, $canManage): array {
                $appointment = $models->get($id);
                abort_if($appointment === null, 404);

                return [...$this->serialize->handle($appointment, $now), 'permissions' => ['update' => $canManage, 'cancel' => $canManage, 'delete' => $canManage,
                    'delete_individual' => $canManage && $appointment->recurrence_group_id === null, 'delete_group' => $canManage && $appointment->recurrence_group_id !== null]];
            })->all()];
    }
}
