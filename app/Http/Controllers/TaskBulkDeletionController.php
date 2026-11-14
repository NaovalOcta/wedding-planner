<?php

namespace App\Http\Controllers;

use App\Actions\Tasks\ResolveTaskOrigin;
use App\Concerns\LocksWeddingCycle;
use App\Http\Requests\BulkDeleteTasksRequest;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TaskBulkDeletionController extends Controller
{
    use LocksWeddingCycle;

    public function __invoke(BulkDeleteTasksRequest $request, Wedding $wedding, ResolveTaskOrigin $origin): RedirectResponse
    {
        $ids = $request->resourceIds();
        $destination = $origin->handle($request, $wedding);

        $this->writer($request, $wedding, function (Wedding $locked) use ($ids): void {
            Gate::authorize('update', $locked);
            $records = $locked->tasks()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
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

        return $origin->afterMutation($request, $wedding, $destination) ?? to_route('weddings.tasks.index', $wedding);
    }
}
