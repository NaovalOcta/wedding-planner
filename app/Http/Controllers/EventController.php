<?php

namespace App\Http\Controllers;

use App\Actions\Events\CancelEvent;
use App\Actions\Events\CreateEvent;
use App\Actions\Events\DeleteEvent;
use App\Actions\Events\ListEvents;
use App\Actions\Events\ReopenEvent;
use App\Actions\Events\RescheduleEvent;
use App\Actions\Events\ResolveEventListReturn;
use App\Actions\Events\ResolveEventMembership;
use App\Actions\Events\RestoreEvent;
use App\Actions\Events\ScheduleEvent;
use App\Actions\Events\UpdateEvent;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Concerns\HandlesEventPersistence;
use App\Http\Requests\Events\EventMutationRequest;
use App\Http\Requests\Events\IndexEventRequest;
use App\Http\Requests\Events\RescheduleEventRequest;
use App\Http\Requests\Events\StoreEventRequest;
use App\Models\Event;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    use HandlesEventPersistence;

    public function __construct(private ResolveEventMembership $members, private ResolveEventListReturn $listReturn) {}

    public function index(IndexEventRequest $request, Wedding $wedding, ListEvents $list): Response|RedirectResponse
    {
        $result = $list->handle($request->user(), $wedding, $request->validated());
        $root = $result['root'];
        $guard = $this->discardStaleProjection($request, $root, 'index');
        if ($guard !== null) {
            return $guard;
        }
        $events = $result['events'];
        if ($events->currentPage() > $events->lastPage()) {
            return to_route('weddings.events.index', [
                'wedding' => $root,
                ...$request->validated(),
                'page' => $events->lastPage(),
            ]);
        }
        $request->attributes->set(ResolveNavigationContext::class, $root);
        request()->attributes->set(ResolveNavigationContext::class, $root);

        return Inertia::render('events/index', ['weddingId' => $root->id, 'timezone' => 'Asia/Jakarta', 'serverNow' => CarbonImmutable::now('Asia/Jakarta')->toIso8601String(),
            'events' => ['data' => $events->items(), 'links' => $events->linkCollection()->all(), 'meta' => ['current_page' => $events->currentPage(), 'last_page' => $events->lastPage(), 'per_page' => $events->perPage(), 'total' => $events->total()]],
            'filters' => ['deleted' => 'active', 'status' => null, 'per_page' => 20, ...$request->validated()],
            'permissions' => ['create' => $request->user()->can('create', [Event::class, $root]), 'view_deleted' => $request->user()->can('viewDeleted', [Event::class, $root])]]);
    }

    public function show(Request $request, Wedding $wedding, Event $event, ListEvents $list): Response|RedirectResponse
    {
        $projection = $list->detail($request->user(), $wedding, $event);

        return $this->renderProjection($request, $projection, 'show');
    }

    public function store(StoreEventRequest $request, Wedding $wedding, CreateEvent $create): RedirectResponse
    {
        return $this->persistEvent(function () use ($request, $wedding, $create): RedirectResponse {
            $event = $create->handle($request->user(), $wedding, $request->validated());

            return $this->saved($request, $wedding, $event, 'create');
        });
    }

    public function update(EventMutationRequest $request, Wedding $wedding, Event $event, UpdateEvent $update): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($request, $wedding, $update->handle($request->user(), $wedding, $event, $request->validated()), 'update'));
    }

    public function schedule(EventMutationRequest $request, Wedding $wedding, Event $event, ScheduleEvent $schedule): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($request, $wedding, $schedule->handle($request->user(), $wedding, $event, $request->validated()), 'schedule'));
    }

    private function saved(Request $request, Wedding $wedding, Event $event, string $operation): RedirectResponse
    {
        Inertia::flash('event_feedback', ['operation' => $operation, 'result' => 'saved', 'version' => $event->lock_version]);

        return to_route('weddings.events.show', [
            'wedding' => $wedding, 'event' => $event, ...$this->listReturn->handle($request, $wedding),
        ]);
    }

    public function reschedule(RescheduleEventRequest $request, Wedding $wedding, Event $event, RescheduleEvent $reschedule): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($request, $wedding, $reschedule->handle($request->user(), $wedding, $event, $request->validated()), 'reschedule'));
    }

    public function cancel(EventMutationRequest $request, Wedding $wedding, Event $event, CancelEvent $cancel): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($request, $wedding, $cancel->handle($request->user(), $wedding, $event, $request->validated()), 'cancel'));
    }

    public function reopen(EventMutationRequest $request, Wedding $wedding, Event $event, ReopenEvent $reopen): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($request, $wedding, $reopen->handle($request->user(), $wedding, $event, $request->validated()), 'reopen'));
    }

    public function destroy(EventMutationRequest $request, Wedding $wedding, Event $event, DeleteEvent $delete): RedirectResponse
    {
        return $this->persistEvent(function () use ($request, $wedding, $event, $delete): RedirectResponse {
            $result = $delete->handle($request->user(), $wedding, $event, $request->validated());
            Inertia::flash('event_feedback', ['operation' => 'delete', 'result' => $result]);

            return to_route('weddings.events.index', ['wedding' => $wedding, ...$this->listReturn->handle($request, $wedding)]);
        });
    }

    public function showDeleted(Request $request, Wedding $wedding, int $deletedEvent, ListEvents $list): Response|RedirectResponse
    {
        $projection = $list->detail($request->user(), $wedding, $deletedEvent, true);

        return $this->renderProjection($request, $projection, 'deleted');
    }

    public function restore(EventMutationRequest $request, Wedding $wedding, int $deletedEvent, RestoreEvent $restore): RedirectResponse
    {
        return $this->persistEvent(function () use ($request, $wedding, $deletedEvent, $restore): RedirectResponse {
            $event = $wedding->events()->onlyTrashed()->findOrFail($deletedEvent);

            return $this->saved($request, $wedding, $restore->handle($request->user(), $wedding, $event, $request->validated()), 'restore');
        });
    }

    /** @param array<string, mixed> $projection */
    private function renderProjection(Request $request, array $projection, string $view): Response|RedirectResponse
    {
        $root = $projection['root'];
        unset($projection['root']);
        $guard = $this->discardStaleProjection($request, $root, $view);
        if ($guard !== null) {
            return $guard;
        }
        $request->attributes->set(ResolveNavigationContext::class, $root);
        request()->attributes->set(ResolveNavigationContext::class, $root);

        return Inertia::render('events/show', [
            ...$projection,
            'listReturn' => $this->listReturn->handle($request, $root, $view === 'deleted'),
        ]);
    }

    /**
     * Discard a projected payload when the parent Wedding changed mid-read.
     * The projection never crosses a planning-cycle boundary; anything
     * affected is re-derived from the locked/current root or abandoned.
     */
    private function discardStaleProjection(Request $request, Wedding $root, string $view): ?RedirectResponse
    {
        $fresh = Wedding::query()->find($root->getKey());
        $sameRoot = $fresh !== null && (string) $fresh->getRawOriginal('id') === (string) $root->getRawOriginal('id');
        $capability = $view === 'deleted' ? 'viewDeleted' : 'viewAny';
        $sameCycle = $sameRoot && (string) $fresh->planning_cycle_version === (string) $root->planning_cycle_version
            && Gate::forUser($request->user())->allows($capability, [Event::class, $fresh]);
        if ($sameCycle) {
            return null;
        }
        $user = $request->user();
        $membership = $sameRoot ? $this->members->handle($user, $fresh) : null;
        if ($sameRoot && $membership?->role === 'owner' && Gate::forUser($user)->allows('view', $fresh)) {
            return redirect()->to(route('weddings.show', $fresh), 303);
        }

        abort($sameRoot ? 403 : 404);
    }
}
