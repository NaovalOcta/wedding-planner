<?php

namespace App\Http\Controllers;

use App\Actions\Tasks\ResolveTaskOrigin;
use App\Concerns\LocksWeddingCycle;
use App\Concerns\PresentsChecklistTasks;
use App\Http\Requests\Checklists\DeleteChecklistRequest;
use App\Http\Requests\Checklists\StoreChecklistRequest;
use App\Http\Requests\Checklists\UpdateChecklistRequest;
use App\Models\Checklist;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ChecklistController extends Controller
{
    use LocksWeddingCycle;
    use PresentsChecklistTasks;

    public function __construct(private ResolveTaskOrigin $origin) {}

    public function index(Request $request, Wedding $wedding): Response
    {
        $this->exactId($wedding, 'id');
        Gate::authorize('viewAny', [Checklist::class, $wedding]);
        $this->seedNavigation($request, $wedding);
        $canManage = Gate::allows('update', $wedding);
        $date = now('Asia/Jakarta')->toDateString();

        return Inertia::render('project/checklist/checklist-manage', [
            ...$this->pageProps($wedding, $canManage),
            'page_context' => ['kind' => 'checklists.index'],
            'checklists' => $this->summaryQuery($wedding, $date)->orderBy('checklists.id')->get()
                ->map(fn (Checklist $checklist): array => $this->presentChecklist($checklist, $canManage)),
        ]);
    }

    public function show(Request $request, Wedding $wedding, Checklist $checklist): Response|JsonResponse
    {
        $this->exactId($wedding, 'id');
        $this->exactId($checklist, 'id');
        Gate::authorize('view', $checklist);
        $this->seedNavigation($request, $wedding);
        $canManage = Gate::allows('update', $wedding);
        $date = now('Asia/Jakarta')->toDateString();
        if (! $request->hasHeader('X-Inertia') && $request->wantsJson()) {
            $tasks = $wedding->tasks()->where('checklist_id', $checklist->id)->orderBy('id')->get();
            $active = $tasks->whereIn('status', ['todo', 'in_progress']);
            $checklist->setAttribute('total_count', $tasks->count());
            foreach (['todo', 'in_progress', 'completed', 'cancelled'] as $status) {
                $checklist->setAttribute($status.'_count', $tasks->where('status', $status)->count());
            }
            foreach (['low', 'medium', 'high'] as $priority) {
                $checklist->setAttribute($priority.'_count', $active->where('priority', $priority)->count());
            }
            $checklist->setAttribute('active_due_date', $active->min(fn (Task $task): string => $task->due_date->format('Y-m-d')));
            $checklist->setAttribute('overdue_count', $active->filter(fn (Task $task): bool => $task->due_date->format('Y-m-d') < $date)->count());

            return response()->json([
                'wedding_id' => $this->exactId($wedding, 'id'),
                'checklist_id' => $this->exactId($checklist, 'id'),
                'checklist' => $this->presentChecklist($checklist, $canManage),
                'tasks' => $tasks->map(fn (Task $task): array => $this->presentTask($task, $canManage)),
            ])->header('Cache-Control', 'private, no-store');
        }

        return Inertia::render('project/checklist/checklist-manage', [
            ...$this->pageProps($wedding, $canManage),
            'page_context' => ['kind' => 'checklists.show', 'resource_id' => $this->exactId($checklist, 'id')],
            'checklists' => [$this->presentChecklist($this->summaryQuery($wedding, $date)->findOrFail($checklist->id), $canManage)],
        ]);
    }

    /** @return Builder<Checklist> */
    private function summaryQuery(Wedding $wedding, string $businessDate): Builder
    {
        $totals = Task::query()->where('wedding_id', $wedding->id)->whereNotNull('checklist_id')
            ->select('checklist_id')
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw("SUM(CASE WHEN status = 'todo' THEN 1 ELSE 0 END) as todo_count")
            ->selectRaw("SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_count")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_count")
            ->selectRaw("SUM(CASE WHEN status IN ('todo', 'in_progress') AND priority = 'high' THEN 1 ELSE 0 END) as high_count")
            ->selectRaw("SUM(CASE WHEN status IN ('todo', 'in_progress') AND priority = 'medium' THEN 1 ELSE 0 END) as medium_count")
            ->selectRaw("SUM(CASE WHEN status IN ('todo', 'in_progress') AND priority = 'low' THEN 1 ELSE 0 END) as low_count")
            ->selectRaw("MIN(CASE WHEN status IN ('todo', 'in_progress') THEN due_date END) as active_due_date")
            ->selectRaw("SUM(CASE WHEN status IN ('todo', 'in_progress') AND due_date < ? THEN 1 ELSE 0 END) as overdue_count", [$businessDate])
            ->groupBy('checklist_id');

        return Checklist::query()->where('checklists.wedding_id', $wedding->id)
            ->leftJoinSub($totals, 'task_summary', 'task_summary.checklist_id', '=', 'checklists.id')
            ->select('checklists.*', 'task_summary.total_count', 'task_summary.todo_count', 'task_summary.in_progress_count', 'task_summary.completed_count', 'task_summary.cancelled_count', 'task_summary.high_count', 'task_summary.medium_count', 'task_summary.low_count', 'task_summary.active_due_date', 'task_summary.overdue_count');
    }

    /** @return array<string, mixed> */
    private function presentChecklist(Checklist $checklist, bool $canManage): array
    {
        $total = (int) $checklist->total_count;
        $todo = (int) $checklist->todo_count;
        $inProgress = (int) $checklist->in_progress_count;
        $completed = (int) $checklist->completed_count;
        $cancelled = (int) $checklist->cancelled_count;
        $matches = [
            'low' => (int) $checklist->low_count > 0,
            'medium' => (int) $checklist->medium_count > 0,
            'high' => (int) $checklist->high_count > 0,
        ];
        $status = match (true) {
            $total === 0 => 'todo',
            $cancelled === $total => 'cancelled',
            $completed > 0 && $completed + $cancelled === $total => 'completed',
            $inProgress > 0 || ($completed > 0 && $todo > 0) => 'in_progress',
            default => 'todo',
        };

        return [
            'id' => $this->exactId($checklist, 'id'),
            'wedding_id' => $this->exactId($checklist, 'wedding_id'),
            'title' => $checklist->title,
            'description' => $checklist->description,
            'created_at' => $checklist->created_at?->toISOString(),
            'updated_at' => $checklist->updated_at?->toISOString(),
            'permissions' => ['update' => $canManage, 'delete' => $canManage],
            'urls' => [
                'show' => route('weddings.checklists.show', [$checklist->wedding_id, $checklist->id], false),
                'update' => route('weddings.checklists.update', [$checklist->wedding_id, $checklist->id], false),
                'destroy' => route('weddings.checklists.destroy', [$checklist->wedding_id, $checklist->id], false),
            ],
            'tasks_count' => $total,
            'completed_tasks_count' => $completed,
            'summary' => [
                'status' => $status,
                'todo_count' => $todo,
                'in_progress_count' => $inProgress,
                'completed_count' => $completed,
                'cancelled_count' => $cancelled,
                'active_priority' => $matches['high'] ? 'high' : ($matches['medium'] ? 'medium' : ($matches['low'] ? 'low' : null)),
                'active_due_date' => $checklist->active_due_date,
                'priority_matches' => $matches,
                'has_overdue' => (int) $checklist->overdue_count > 0,
            ],
        ];
    }

    public function store(StoreChecklistRequest $request, Wedding $wedding): RedirectResponse
    {
        $this->exactId($wedding, 'id');
        $origin = $this->origin;
        $destination = $origin->handle($request, $wedding);
        $checklist = $this->writer($request, $wedding, fn (Wedding $locked) => $locked->checklists()->create($request->checklistData()));

        return $origin->afterMutation($request, $wedding, $destination) ?? to_route('weddings.checklists.show', [$wedding, $checklist]);
    }

    public function update(UpdateChecklistRequest $request, Wedding $wedding, Checklist $checklist): RedirectResponse
    {
        $this->exactId($wedding, 'id');
        $this->exactId($checklist, 'id');
        $origin = $this->origin;
        $destination = $origin->handle($request, $wedding);
        $this->writer($request, $wedding, fn (Wedding $locked) => $locked->checklists()->lockForUpdate()->findOrFail($checklist->id)->update($request->checklistData()));

        return $origin->afterMutation($request, $wedding, $destination) ?? to_route('weddings.checklists.show', [$wedding, $checklist]);
    }

    public function destroy(DeleteChecklistRequest $request, Wedding $wedding, Checklist $checklist): RedirectResponse
    {
        $this->exactId($wedding, 'id');
        $this->exactId($checklist, 'id');
        $origin = $this->origin;
        $destination = $origin->handle($request, $wedding);
        $this->writer($request, $wedding, function (Wedding $locked) use ($checklist): void {
            $current = $locked->checklists()->lockForUpdate()->findOrFail($checklist->id);
            Gate::authorize('delete', $current);

            if ($current->tasks()->where('wedding_id', '!=', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'checklist' => __('Checklist ownership integrity could not be verified.'),
                ]);
            }

            $current->delete();
        });

        return $origin->afterMutation($request, $wedding, $destination) ?? to_route('weddings.checklists.index', $wedding);
    }
}
