<?php

namespace App\Concerns;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Actions\Weddings\ResolveWeddingMembership;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

trait PresentsChecklistTasks
{
    private function seedNavigation(Request $request, Wedding $wedding): void
    {
        $membership = (new ResolveWeddingMembership)->handle($request->user(), $wedding);
        if ($membership?->role !== 'owner' || $wedding->onboarding_status === 'completed') {
            $request->attributes->set(ResolveNavigationContext::class, $wedding);
        }
    }

    private function exactId(Model $model, string $field): string
    {
        $raw = $model->getRawOriginal($field);
        abort_unless(is_int($raw) || is_string($raw), 404);
        try {
            $parsed = (new ParseChecklistTaskIdentifier)->handle($raw);
        } catch (\InvalidArgumentException) {
            abort(404);
        }
        if ($field === 'id') {
            abort_unless((string) $model->getKey() === (string) $parsed, 404);
        }

        return (string) $parsed;
    }

    /** @return array<string, mixed> */
    private function pageProps(Wedding $wedding, bool $canManage): array
    {
        return [
            'wedding' => ['id' => $this->exactId($wedding, 'id')],
            'business_date' => now('Asia/Jakarta')->toDateString(),
            'business_timezone' => 'Asia/Jakarta',
            'permissions' => ['createChecklist' => $canManage, 'createTask' => $canManage,
                'bulkDeleteChecklists' => $canManage, 'bulkDeleteTasks' => $canManage],
            'urls' => [
                'recovery' => route('dashboard', absolute: false),
                'checklistsIndex' => route('weddings.checklists.index', $wedding, false),
                'tasksIndex' => route('weddings.tasks.index', $wedding, false),
                'storeChecklist' => route('weddings.checklists.store', $wedding, false),
                'storeTask' => route('weddings.tasks.store', $wedding, false),
                'bulkDeleteChecklists' => route('weddings.checklists.bulk-destroy', $wedding, false),
                'bulkDeleteTasks' => route('weddings.tasks.bulk-destroy', $wedding, false),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function presentTask(Task $task, bool $canManage): array
    {
        return [
            'id' => $this->exactId($task, 'id'), 'wedding_id' => $this->exactId($task, 'wedding_id'),
            'checklist_id' => $task->getRawOriginal('checklist_id') === null ? null : $this->exactId($task, 'checklist_id'),
            'title' => $task->title, 'description' => $task->description, 'status' => $task->status, 'priority' => $task->priority,
            'due_date' => $task->due_date->format('Y-m-d'), 'completed_at' => $task->completed_at?->toISOString(),
            'created_at' => $task->created_at?->toISOString(), 'updated_at' => $task->updated_at?->toISOString(),
            'permissions' => ['update' => $canManage, 'delete' => $canManage],
            'urls' => [
                'update' => route('weddings.tasks.update', [$task->wedding_id, $task->id], false),
                'destroy' => route('weddings.tasks.destroy', [$task->wedding_id, $task->id], false),
            ],
        ];
    }
}
