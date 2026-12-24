<?php

namespace App\Http\Controllers;

use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\ResolveTaskOrigin;
use App\Actions\Tasks\UpdateTask;
use App\Concerns\LocksWeddingCycle;
use App\Concerns\PresentsChecklistTasks;
use App\Http\Requests\Tasks\DeleteTaskRequest;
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
    use LocksWeddingCycle;
    use PresentsChecklistTasks;

    public function __construct(private ResolveTaskOrigin $origin) {}

    public function index(Request $request, Wedding $wedding): Response
    {
        $this->exactId($wedding, 'id');
        Gate::authorize('viewAny', [Task::class, $wedding]);
        $this->seedNavigation($request, $wedding);
        $canManage = Gate::allows('update', $wedding);

        return Inertia::render('project/checklist/task-manage', [
            ...$this->pageProps($wedding, $canManage),
            'page_context' => ['kind' => 'tasks.index'],
            'tasks' => $wedding->tasks()->orderBy('id')->get()->map(fn (Task $task): array => $this->presentTask($task, $canManage)),
            'checklists' => $wedding->checklists()->orderBy('id')->get(['id', 'title'])->map(fn ($checklist): array => ['id' => $this->exactId($checklist, 'id'), 'title' => $checklist->title]),
        ]);
    }

    public function show(Wedding $wedding, Task $task): RedirectResponse
    {
        $this->exactId($wedding, 'id');
        $this->exactId($task, 'id');
        Gate::authorize('view', $task);

        return to_route('weddings.tasks.index', $wedding);
    }

    public function store(StoreTaskRequest $request, Wedding $wedding, CreateTask $createTask): RedirectResponse
    {
        $this->exactId($wedding, 'id');
        $origin = $this->origin;
        $destination = $origin->handle($request, $wedding);
        $task = $this->writer($request, $wedding, fn (Wedding $locked) => $createTask->handle($request->user(), $locked, $request->taskData()));

        return $origin->afterMutation($request, $wedding, $destination) ?? to_route('weddings.tasks.show', [$wedding, $task]);
    }

    public function update(UpdateTaskRequest $request, Wedding $wedding, Task $task, UpdateTask $updateTask): RedirectResponse
    {
        $this->exactId($wedding, 'id');
        $this->exactId($task, 'id');
        $origin = $this->origin;
        $destination = $origin->handle($request, $wedding);
        $this->writer($request, $wedding, fn (Wedding $locked) => $updateTask->handle($request->user(), $locked, $task, $request->taskData()));

        return $origin->afterMutation($request, $wedding, $destination) ?? to_route('weddings.tasks.show', [$wedding, $task]);
    }

    public function destroy(DeleteTaskRequest $request, Wedding $wedding, Task $task): RedirectResponse
    {
        $this->exactId($wedding, 'id');
        $this->exactId($task, 'id');
        $origin = $this->origin;
        $destination = $origin->handle($request, $wedding);
        $this->writer($request, $wedding, function (Wedding $locked) use ($task): void {
            $current = $locked->tasks()->lockForUpdate()->findOrFail($task->id);
            Gate::authorize('delete', $current);
            $current->delete();
        });

        return $origin->afterMutation($request, $wedding, $destination) ?? to_route('weddings.tasks.index', $wedding);
    }
}
