<?php

namespace App\Actions\Tasks;

use App\Models\Checklist;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ResolveTaskOrigin
{
    public function afterMutation(Request $request, Wedding $wedding, ?RedirectResponse $destination): ?RedirectResponse
    {
        $origin = $request->header('X-CTM-Origin');
        if ($destination !== null && is_string($origin) && preg_match('/^checklists\.show:([1-9][0-9]*)$/D', $origin, $matches)) {
            try {
                $id = (new ParseChecklistTaskIdentifier)->handle($matches[1]);
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['origin' => __('The requested navigation context is not available.')]);
            }
            $checklist = $wedding->checklists()->find($id);
            if ($checklist === null || ! Gate::allows('view', $checklist)) {
                return to_route('weddings.checklists.index', $wedding);
            }
        }

        if ($destination !== null) {
            Gate::authorize('view', $wedding);
        }

        return $destination;
    }

    public function handle(Request $request, Wedding $wedding): ?RedirectResponse
    {
        $origin = $request->header('X-CTM-Origin');
        if ($origin === null) {
            return null;
        }
        if ($origin === 'checklists.index') {
            if (Gate::allows('viewAny', [Checklist::class, $wedding])) {
                return to_route('weddings.checklists.index', $wedding);
            }
        }
        if ($origin === 'tasks.index') {
            if (Gate::allows('viewAny', [Task::class, $wedding])) {
                return to_route('weddings.tasks.index', $wedding);
            }
        }
        if (is_string($origin) && preg_match('/^checklists\.show:([1-9][0-9]*)$/D', $origin, $matches)) {
            try {
                $id = (new ParseChecklistTaskIdentifier)->handle($matches[1]);
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['origin' => __('The requested navigation context is not available.')]);
            }
            $checklist = $wedding->checklists()->find($id);
            if ($checklist !== null && Gate::allows('view', $checklist)) {
                return to_route('weddings.checklists.show', [$wedding, $checklist]);
            }
        }

        throw ValidationException::withMessages(['origin' => __('The requested navigation context is not available.')]);
    }
}
