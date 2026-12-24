<?php

namespace App\Http\Controllers;

use App\Actions\Events\CreateRundownItem;
use App\Actions\Events\DeleteRundownItem;
use App\Actions\Events\ResolveEventListReturn;
use App\Actions\Events\UpdateRundownItem;
use App\Concerns\HandlesEventPersistence;
use App\Http\Requests\Events\RundownItemRequest;
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class RundownItemController extends Controller
{
    use HandlesEventPersistence;

    public function __construct(private ResolveEventListReturn $listReturn) {}

    public function store(RundownItemRequest $request, Wedding $wedding, Event $event, CreateRundownItem $create): RedirectResponse
    {
        return $this->persistEvent(function () use ($request, $wedding, $event, $create): RedirectResponse {
            $create->handle($request->user(), $wedding, $event, $request->validated());

            return $this->saved($request, $wedding, $event, 'rundown_create');
        });
    }

    public function update(RundownItemRequest $request, Wedding $wedding, Event $event, RundownItem $rundownItem, UpdateRundownItem $update): RedirectResponse
    {
        return $this->persistEvent(function () use ($request, $wedding, $event, $rundownItem, $update): RedirectResponse {
            $update->handle($request->user(), $wedding, $event, $rundownItem, $request->validated());

            return $this->saved($request, $wedding, $event, 'rundown_update');
        });
    }

    public function destroy(RundownItemRequest $request, Wedding $wedding, Event $event, RundownItem $rundownItem, DeleteRundownItem $delete): RedirectResponse
    {
        return $this->persistEvent(function () use ($request, $wedding, $event, $rundownItem, $delete): RedirectResponse {
            $delete->handle($request->user(), $wedding, $event, $rundownItem, $request->validated());

            return $this->saved($request, $wedding, $event, 'rundown_delete');
        });
    }

    private function saved(RundownItemRequest $request, Wedding $wedding, Event $event, string $operation): RedirectResponse
    {
        Inertia::flash('event_feedback', ['operation' => $operation, 'result' => 'saved', 'version' => $event->refresh()->lock_version]);

        return to_route('weddings.events.show', [
            'wedding' => $wedding, 'event' => $event, ...$this->listReturn->handle($request, $wedding),
        ]);
    }
}
