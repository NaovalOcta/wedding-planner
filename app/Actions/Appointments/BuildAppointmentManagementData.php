<?php

namespace App\Actions\Appointments;

use App\Actions\Weddings\ResolveNavigationContext;
use App\Actions\WeddingVendors\ListWeddingVendors;
use App\Concerns\AppointmentQueryRules;
use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class BuildAppointmentManagementData
{
    use AppointmentQueryRules;

    public function __construct(private ListAppointmentCards $list, private SummarizeAppointments $summary, private ListWeddingVendors $vendors) {}

    /** @return array<string, mixed> */
    public function handle(User $user, Wedding $wedding, Request $request, Appointment|RecurrenceGroup|null $focus = null): array
    {
        Gate::forUser($user)->authorize('viewAny', [Appointment::class, $wedding]);
        $request->attributes->set(ResolveNavigationContext::class, $wedding);
        request()->attributes->set(ResolveNavigationContext::class, $wedding);
        $filters = $this->appointmentFilters($request->query());
        $resolved = null;
        $resolve = function () use (&$resolved, $user, $wedding, $filters, $focus): array {
            return $resolved ??= DB::transaction(function () use ($user, $wedding, $filters, $focus): array {
                $now = CarbonImmutable::now('Asia/Jakarta');
                $result = ['appointments' => $this->page($this->list->handle($user, $wedding, $filters, $now)), ...$this->summary->handle($user, $wedding, $now)];
                if ($focus instanceof Appointment) {
                    $result['appointment'] = $this->list->detail($user, $wedding, $focus, $now);
                    $group = $focus->recurrence_group_id === null ? null : $wedding->recurrenceGroups()->withCount('appointments')->findOrFail($focus->recurrence_group_id);
                    $result['recurrenceGroupSummary'] = $group === null ? null : ['id' => (string) $group->getRawOriginal('id'), 'kind' => 'recurring', 'anchor_date' => $group->anchor_date->format('Y-m-d'),
                        'recurrence_interval' => $group->recurrence_interval, 'recurrence_unit' => $group->recurrence_unit->value, 'requested_count' => $group->recurrence_count,
                        'surviving_count' => $group->appointments_count, 'permissions' => ['delete' => $user->can('update', $wedding)]];
                } elseif ($focus instanceof RecurrenceGroup) {
                    $result['group'] = $this->list->detail($user, $wedding, $focus, $now);
                }

                return $result;
            });
        };
        $props = ['weddingId' => (string) $wedding->getRawOriginal('id'), 'filters' => $filters, 'permissions' => ['create' => $user->can('update', $wedding)]];
        $keys = ['appointments', 'statistics', 'nearestAppointments', 'assessedAt'];
        if ($focus instanceof Appointment) {
            $keys = [...$keys, 'appointment', 'recurrenceGroupSummary'];
        } elseif ($focus instanceof RecurrenceGroup) {
            $keys[] = 'group';
        }
        foreach ($keys as $key) {
            $props[$key] = fn () => $resolve()[$key];
        }
        $props['vendorSelector'] = Inertia::optional(function () use ($user, $wedding, $request): array {
            $page = $this->vendors->selector($user, $wedding, $request->only(['vendor_q', 'vendor_page', 'vendor_per_page']));
            $page->setCollection($page->getCollection()->map(fn (WeddingVendor $vendor): array => ['id' => (string) $vendor->getRawOriginal('id'), 'vendor_name' => $vendor->vendor_name,
                'budget_category' => ['id' => (string) $vendor->budgetCategory->getRawOriginal('id'), 'name' => $vendor->budgetCategory->name], 'booking_status' => $vendor->booking_status->value, 'priority' => $vendor->priority->value]));

            return $this->page($page);
        });

        return $props;
    }

    /** @return array<string, mixed> */
    private function page(LengthAwarePaginator $page): array
    {
        return ['data' => $page->items(), 'links' => $page->linkCollection()->all(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()]];
    }
}
