<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ListEvents
{
    public function __construct(private SerializeEventData $serialize, private ResolveEventMembership $membership, private EvaluateEventWarnings $eventWarnings, private EvaluateRundownWarnings $rundownWarnings) {}

    /** @param array<string, mixed> $filters
     * @return array{root: Wedding, events: LengthAwarePaginator<int, non-empty-array<string, mixed>>}
     */
    public function handle(User $user, Wedding $wedding, array $filters = []): array
    {
        $wedding = Wedding::findOrFail($wedding->id);
        Gate::forUser($user)->authorize('viewAny', [Event::class, $wedding]);
        Validator::make($filters, ['status' => ['nullable', Rule::enum(EventStatus::class)], 'deleted' => ['sometimes', 'in:active,only'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']])->validate();
        $deleted = ($filters['deleted'] ?? 'active') === 'only';
        if ($deleted) {
            Gate::forUser($user)->authorize('viewDeleted', [Event::class, $wedding]);
        }
        $query = $deleted ? $wedding->events()->onlyTrashed() : $wedding->events();
        $now = CarbonImmutable::now('UTC')->startOfSecond();
        if (! empty($filters['status'])) {
            if ($filters['status'] === EventStatus::Completed->value) {
                $query->where(fn ($q) => $q->where('status', EventStatus::Completed->value)->orWhere(fn ($q) => $q->where('status', EventStatus::Scheduled->value)->where('end_at', '<=', $now)));
            } elseif ($filters['status'] === EventStatus::Scheduled->value) {
                $query->where('status', EventStatus::Scheduled->value)->where('end_at', '>', $now);
            } else {
                $query->where('status', $filters['status']);
            }
        }
        $owner = $this->membership->handle($user, $wedding)?->role === 'owner';
        $result = $query->with('rundownItems')->orderByRaw('start_at IS NULL')->orderBy('start_at')->orderBy('id')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();
        $comparators = $this->eventWarnings->comparators($wedding, new Event, $now);

        $paginator = $result->through(function (Event $event) use ($wedding, $now, $owner, $comparators): array {
            $items = array_values($event->rundownItems->map(fn (RundownItem $item): array => ['id' => $item->id, 'start_at' => $item->start_at, 'end_at' => $item->end_at])->all());
            $warnings = [...$this->eventWarnings->handle($wedding, $event, $comparators->filter(fn (Event $peer): bool => $peer->id !== $event->id), $now), ...$this->rundownWarnings->handle($event, $items)];
            usort($warnings, fn (array $a, array $b): int => strcmp($a['code'], $b['code']));

            return [...$this->serialize->handle($event, $now, $owner, $wedding->status !== 'Cancelled'), 'warnings' => $warnings];
        });

        return ['root' => $wedding, 'events' => $paginator];
    }

    /** @return array<string, mixed> */
    public function detail(User $user, Wedding $wedding, Event|int $event, bool $deleted = false): array
    {
        $wedding = Wedding::findOrFail($wedding->id); // action-loaded root, used for provenance
        Gate::forUser($user)->authorize($deleted ? 'viewDeleted' : 'viewAny', [Event::class, $wedding]);
        $current = ($deleted ? $wedding->events()->onlyTrashed() : $wedding->events())->findOrFail($event instanceof Event ? $event->id : $event);
        $now = CarbonImmutable::now('UTC')->startOfSecond();
        $owner = $this->membership->handle($user, $wedding)?->role === 'owner';
        $dto = $this->serialize->handle($current, $now, $owner, $wedding->status !== 'Cancelled');
        $items = $current->rundownItems()->orderBy('id')->get();
        $toArray = fn (RundownItem $item): array => ['id' => $item->id, 'activity_name' => $item->activity_name, 'description' => $item->description, 'start_at' => $item->start_at?->setTimezone('Asia/Jakarta')->toIso8601String(), 'end_at' => $item->end_at?->setTimezone('Asia/Jakarta')->toIso8601String(), 'permissions' => ['update' => $dto['permissions']['manage_rundown'], 'delete' => $dto['permissions']['manage_rundown']]];
        $warningItems = array_values($items->map(fn (RundownItem $item): array => ['id' => $item->id, 'start_at' => $item->start_at, 'end_at' => $item->end_at])->all());
        $scheduled = $items->filter(fn (RundownItem $item): bool => $item->start_at !== null)->sortBy([['start_at', 'asc'], ['end_at', 'asc'], ['id', 'asc']]);
        $warnings = [...$this->eventWarnings->handle($wedding, $current, $this->eventWarnings->comparators($wedding, $current, $now), $now), ...$this->rundownWarnings->handle($current, $warningItems)];
        usort($warnings, fn (array $a, array $b): int => strcmp($a['code'], $b['code']));

        return ['root' => $wedding, 'weddingId' => $wedding->id, 'timezone' => 'Asia/Jakarta', 'serverNow' => $now->setTimezone('Asia/Jakarta')->toIso8601String(), 'event' => $dto,
            'rundown' => ['scheduled' => $scheduled->map($toArray)->values()->all(), 'unscheduled' => $items->filter(fn (RundownItem $item): bool => $item->start_at === null)->map($toArray)->values()->all()], 'warnings' => $warnings];
    }
}
