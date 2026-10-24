<?php

namespace App\Http\Controllers;

use App\Actions\Events\CancelEvent;
use App\Actions\Events\CreateEvent;
use App\Actions\Events\DeleteEvent;
use App\Actions\Events\ListEvents;
use App\Actions\Events\ReopenEvent;
use App\Actions\Events\RescheduleEvent;
use App\Actions\Events\RestoreEvent;
use App\Actions\Events\ScheduleEvent;
use App\Actions\Events\UpdateEvent;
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
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    use HandlesEventPersistence;

    public function index(IndexEventRequest $request, Wedding $wedding, ListEvents $list): Response
    {
        $events = $list->handle($request->user(), $wedding, $request->validated());

        return Inertia::render('events/index', ['weddingId' => $wedding->id, 'timezone' => 'Asia/Jakarta', 'serverNow' => CarbonImmutable::now('Asia/Jakarta')->toIso8601String(),
            'events' => ['data' => $events->items(), 'links' => $events->linkCollection()->all(), 'meta' => ['current_page' => $events->currentPage(), 'last_page' => $events->lastPage(), 'per_page' => $events->perPage(), 'total' => $events->total()]],
            'filters' => ['deleted' => 'active', 'status' => null, 'per_page' => 20, ...$request->validated()],
            'permissions' => ['create' => $request->user()->can('create', [Event::class, $wedding]), 'view_deleted' => $request->user()->can('viewDeleted', [Event::class, $wedding])]]);
    }

    public function show(Request $request, Wedding $wedding, Event $event, ListEvents $list): Response
    {
        return Inertia::render('events/show', $list->detail($request->user(), $wedding, $event));
    }

    public function store(StoreEventRequest $request, Wedding $wedding, CreateEvent $create): RedirectResponse
    {
        return $this->persistEvent(function () use ($request, $wedding, $create): RedirectResponse {
            $event = $create->handle($request->user(), $wedding, $request->validated());

            return $this->saved($wedding, $event, 'create');
        });
    }

    public function update(EventMutationRequest $request, Wedding $wedding, Event $event, UpdateEvent $update): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($wedding, $update->handle($request->user(), $wedding, $event, $request->validated()), 'update'));
    }

    public function schedule(EventMutationRequest $request, Wedding $wedding, Event $event, ScheduleEvent $schedule): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($wedding, $schedule->handle($request->user(), $wedding, $event, $request->validated()), 'schedule'));
    }

    private function saved(Wedding $wedding, Event $event, string $operation): RedirectResponse
    {
        Inertia::flash('event_feedback', ['operation' => $operation, 'result' => 'saved', 'version' => $event->lock_version]);

        return to_route('weddings.events.show', [$wedding, $event]);
    }

    public function reschedule(RescheduleEventRequest $request, Wedding $wedding, Event $event, RescheduleEvent $reschedule): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($wedding, $reschedule->handle($request->user(), $wedding, $event, $request->validated()), 'reschedule'));
    }

    public function cancel(EventMutationRequest $request, Wedding $wedding, Event $event, CancelEvent $cancel): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($wedding, $cancel->handle($request->user(), $wedding, $event, $request->validated()), 'cancel'));
    }

    public function reopen(EventMutationRequest $request, Wedding $wedding, Event $event, ReopenEvent $reopen): RedirectResponse
    {
        return $this->persistEvent(fn (): RedirectResponse => $this->saved($wedding, $reopen->handle($request->user(), $wedding, $event, $request->validated()), 'reopen'));
    }

    public function destroy(EventMutationRequest $request, Wedding $wedding, Event $event, DeleteEvent $delete): RedirectResponse
    {
        return $this->persistEvent(function () use ($request, $wedding, $event, $delete): RedirectResponse {
            $result = $delete->handle($request->user(), $wedding, $event, $request->validated());
            Inertia::flash('event_feedback', ['operation' => 'delete', 'result' => $result]);

            return to_route('weddings.events.index', $wedding);
        });
    }

    public function showDeleted(Request $request, Wedding $wedding, int $deletedEvent, ListEvents $list): Response
    {
        return Inertia::render('events/show', $list->detail($request->user(), $wedding, $deletedEvent, true));
    }

    public function restore(EventMutationRequest $request, Wedding $wedding, int $deletedEvent, RestoreEvent $restore): RedirectResponse
    {
        return $this->persistEvent(function () use ($request, $wedding, $deletedEvent, $restore): RedirectResponse {
            $event = $wedding->events()->onlyTrashed()->findOrFail($deletedEvent);

            return $this->saved($wedding, $restore->handle($request->user(), $wedding, $event, $request->validated()), 'restore');
        });
    }
}
