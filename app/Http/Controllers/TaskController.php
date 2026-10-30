<?php

namespace App\Http\Controllers;

use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\ResolveTaskOrigin;
use App\Actions\Tasks\UpdateTask;
use App\Http\Requests\Tasks\StoreTaskRequest;
use App\Http\Requests\Tasks\UpdateTaskRequest;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function index(Wedding $wedding): Response
    {
        Gate::authorize('viewAny', [Task::class, $wedding]);
        $canManage = Gate::allows('update', $wedding);

        return Inertia::render('tasks/index', [
            'wedding' => $wedding,
            'tasks' => $wedding->tasks()->get()->map(fn (Task $task): array => [
                ...$task->toArray(),
                'permissions' => ['update' => $canManage, 'delete' => $canManage],
            ]),
            'checklists' => $wedding->checklists()->get(['id', 'title']),
            'permissions' => ['create' => Gate::allows('create', [Task::class, $wedding]), 'bulkDelete' => Gate::allows('update', $wedding)],
        ]);
    }

    public function show(Wedding $wedding, Task $task): Response
    {
        Gate::authorize('view', $task);

        return Inertia::render('tasks/show', [
            'wedding' => $wedding,
            'task' => $task,
            'checklists' => $wedding->checklists()->get(['id', 'title']),
            'permissions' => ['update' => Gate::allows('update', $task), 'delete' => Gate::allows('delete', $task)],
        ]);
    }

    public function store(StoreTaskRequest $request, Wedding $wedding, CreateTask $createTask): RedirectResponse
    {
        $destination = app(ResolveTaskOrigin::class)->handle($request, $wedding);
        $task = $createTask->handle($request->user(), $wedding, $request->taskData());

        return app(ResolveTaskOrigin::class)->afterMutation($request, $wedding, $destination) ?? to_route('weddings.tasks.show', [$wedding, $task]);
    }

    public function update(UpdateTaskRequest $request, Wedding $wedding, Task $task, UpdateTask $updateTask): RedirectResponse
    {
        $destination = app(ResolveTaskOrigin::class)->handle($request, $wedding);
        $updateTask->handle($request->user(), $wedding, $task, $request->taskData());

        return app(ResolveTaskOrigin::class)->afterMutation($request, $wedding, $destination) ?? to_route('weddings.tasks.show', [$wedding, $task]);
    }

    public function destroy(Request $request, Wedding $wedding, Task $task): RedirectResponse
    {
        Gate::authorize('delete', $task);
        $destination = app(ResolveTaskOrigin::class)->handle($request, $wedding);
        $task->delete();

        return app(ResolveTaskOrigin::class)->afterMutation($request, $wedding, $destination) ?? to_route('weddings.tasks.index', $wedding);
    }
}
