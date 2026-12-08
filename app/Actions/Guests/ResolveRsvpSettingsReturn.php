<?php

namespace App\Actions\Guests;

use App\Models\User;
use App\Models\Wedding;
use Illuminate\Http\Request;

class ResolveRsvpSettingsReturn
{
    public function handle(Request $request, Wedding $wedding): ?string
    {
        $actor = $request->user();
        $actor = $actor instanceof User ? $actor->fresh() : null;
        $current = Wedding::query()->find($wedding->getRawOriginal('id'));

        if (! $actor instanceof User || ! $actor->isEligibleForWeddingInvitation()
            || $current === null || $actor->cannot('view', $current)) {
            return null;
        }

        $query = $request->query();
        if (($query['return_to'] ?? null) !== 'guests') {
            return route('weddings.rsvp-settings.show', $current);
        }

        $validator = validator($query, [
            'search' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'in:active,hadir,tidak_hadir,without_rsvp,removed,pending'],
            'sort' => ['nullable', 'in:name,created_at,id'],
            'direction' => ['nullable', 'in:asc,desc'],
            'page' => ['integer', 'min:1'],
            'per_page' => ['integer', 'between:1,100'],
        ]);

        $filters = $validator->fails() ? [] : $validator->validated();

        return route('weddings.guests.index', ['wedding' => $current, ...$filters]);
    }
}
