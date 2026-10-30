<?php

namespace App\Http\Controllers;

use App\Http\Requests\Checklists\StoreChecklistRequest;
use App\Http\Requests\Checklists\UpdateChecklistRequest;
use App\Models\Checklist;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ChecklistController extends Controller
{
    public function index(Request $request, Wedding $wedding): Response
    {
        Gate::authorize('viewAny', [Checklist::class, $wedding]);
        $canManage = Gate::allows('update', $wedding);
        $businessDate = now('Asia/Jakarta')->toDateString();

        return Inertia::render('checklists/index', [
            'wedding' => $wedding,
            'business_date' => $businessDate,
            'business_timezone' => 'Asia/Jakarta',
            'checklists' => $this->summaryQuery($wedding, $businessDate)->get()->map(fn (Checklist $checklist): array => [
                ...$this->presentChecklist($checklist),
                'permissions' => ['update' => $canManage, 'delete' => $canManage],
            ]),
            'checklistChildren' => Inertia::optional(function () use ($request, $wedding, $canManage): array {
                $validated = $request->validate(['checklist_id' => ['required', 'integer', 'min:1']]);
                $checklist = $wedding->checklists()->findOrFail($validated['checklist_id']);
                Gate::authorize('view', $checklist);

                return [
                    'wedding_id' => $wedding->id,
                    'checklist_id' => $checklist->id,
                    'tasks' => $wedding->tasks()->where('checklist_id', $checklist->id)->orderBy('id')->get()->map(fn (Task $task): array => [
                        ...$task->toArray(),
                        'permissions' => ['update' => $canManage, 'delete' => $canManage],
                    ]),
                ];
            }),
            'permissions' => ['create' => Gate::allows('create', [Checklist::class, $wedding]), 'bulkDelete' => Gate::allows('update', $wedding)],
        ]);
    }

    public function show(Wedding $wedding, Checklist $checklist): Response
    {
        Gate::authorize('view', $checklist);
        $canManage = Gate::allows('update', $wedding);
        $businessDate = now('Asia/Jakarta')->toDateString();

        return Inertia::render('checklists/show', [
            'wedding' => $wedding,
            'business_date' => $businessDate,
            'business_timezone' => 'Asia/Jakarta',
            'checklist' => $this->presentChecklist($this->summaryQuery($wedding, $businessDate)->findOrFail($checklist->id)),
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
    private function presentChecklist(Checklist $checklist): array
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
        $data = $checklist->toArray();
        foreach (['total_count', 'todo_count', 'in_progress_count', 'completed_count', 'cancelled_count', 'high_count', 'medium_count', 'low_count', 'active_due_date', 'overdue_count'] as $field) {
            unset($data[$field]);
        }

        return [
            ...$data,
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
        $checklist = $wedding->checklists()->create($request->checklistData());

        if ($request->header('X-CTM-Origin') === 'checklists.index') {
            return to_route('weddings.checklists.index', $wedding);
        }

        return to_route('weddings.checklists.show', [$wedding, $checklist]);
    }

    public function update(UpdateChecklistRequest $request, Wedding $wedding, Checklist $checklist): RedirectResponse
    {
        $checklist->update($request->checklistData());

        if ($request->header('X-CTM-Origin') === 'checklists.index') {
            return to_route('weddings.checklists.index', $wedding);
        }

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
