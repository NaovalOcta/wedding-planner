<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkDeleteTasksRequest;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TaskBulkDeletionController extends Controller
{
    public function __invoke(BulkDeleteTasksRequest $request, Wedding $wedding): RedirectResponse
    {
        $ids = $request->resourceIds();

        DB::transaction(function () use ($wedding, $ids): void {
            $parent = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            Gate::authorize('update', $parent);
            $records = $parent->tasks()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($records->count() !== count($ids)) {
                throw ValidationException::withMessages(['ids' => __('The resource selection has changed. Reload and try again.')]);
            }
            foreach ($records as $record) {
                Gate::authorize('delete', $record);
            }

            foreach ($records as $record) {
                if (! $record->delete()) {
                    throw new RuntimeException('The selected resources could not be deleted.');
                }
            }
        });

        return to_route('weddings.tasks.index', $wedding);
    }
}
