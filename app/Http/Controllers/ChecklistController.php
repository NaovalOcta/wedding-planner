<?php

namespace App\Http\Controllers;

use App\Http\Requests\Checklists\StoreChecklistRequest;
use App\Http\Requests\Checklists\UpdateChecklistRequest;
use App\Models\Checklist;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ChecklistController extends Controller
{
    public function index(Wedding $wedding): Response
    {
        Gate::authorize('viewAny', [Checklist::class, $wedding]);
        $canManage = Gate::allows('update', $wedding);

        return Inertia::render('checklists/index', [
            'wedding' => $wedding,
            'checklists' => $wedding->checklists()->withCount(['tasks', 'tasks as completed_tasks_count' => fn ($query) => $query->where('status', 'completed')])->get()->map(fn (Checklist $checklist): array => [
                ...$checklist->toArray(),
                'permissions' => ['update' => $canManage, 'delete' => $canManage],
            ]),
            'permissions' => ['create' => Gate::allows('create', [Checklist::class, $wedding]), 'bulkDelete' => Gate::allows('update', $wedding)],
        ]);
    }

    public function show(Wedding $wedding, Checklist $checklist): Response
    {
        Gate::authorize('view', $checklist);
        $canManage = Gate::allows('update', $wedding);

        return Inertia::render('checklists/show', [
            'wedding' => $wedding,
            'checklist' => $wedding->checklists()->withCount(['tasks', 'tasks as completed_tasks_count' => fn ($query) => $query->where('status', 'completed')])->findOrFail($checklist->id),
            'tasks' => $wedding->tasks()->where('checklist_id', $checklist->id)->get()->map(fn (Task $task): array => [
                ...$task->toArray(),
                'permissions' => ['update' => $canManage, 'delete' => $canManage],
            ]),
            'checklists' => $wedding->checklists()->get(['id', 'title']),
            'permissions' => [
                'update' => Gate::allows('update', $checklist),
                'delete' => Gate::allows('delete', $checklist),
                'createTask' => Gate::allows('create', [Task::class, $wedding]),
                'bulkDeleteTasks' => Gate::allows('update', $wedding),
            ],
        ]);
    }

    public function store(StoreChecklistRequest $request, Wedding $wedding): RedirectResponse
    {
        $checklist = $wedding->checklists()->create($request->checklistData());

        return to_route('weddings.checklists.show', [$wedding, $checklist]);
    }

    public function update(UpdateChecklistRequest $request, Wedding $wedding, Checklist $checklist): RedirectResponse
    {
        $checklist->update($request->checklistData());

        return to_route('weddings.checklists.show', [$wedding, $checklist]);
    }

    public function destroy(Wedding $wedding, Checklist $checklist): RedirectResponse
    {
        DB::transaction(function () use ($wedding, $checklist): void {
            $parent = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            $current = $parent->checklists()->lockForUpdate()->findOrFail($checklist->id);
            Gate::authorize('delete', $current);

            if ($current->tasks()->where('wedding_id', '!=', $parent->id)->exists()) {
                throw ValidationException::withMessages([
                    'checklist' => __('Checklist ownership integrity could not be verified.'),
                ]);
            }

            $current->delete();
        });

        return to_route('weddings.checklists.index', $wedding);
    }
}
