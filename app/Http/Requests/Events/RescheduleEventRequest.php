<?php

namespace App\Http\Requests\Events;

class RescheduleEventRequest extends EventMutationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'title' => ['prohibited'], 'description' => ['prohibited'], 'location' => ['prohibited'],
            'rundown_items' => ['sometimes', 'array'], 'rundown_items.*' => ['array:id,start_at,end_at'], 'rundown_items.*.id' => ['required', 'integer', 'distinct'],
            'rundown_items.*.start_at' => ['present', 'nullable', 'string'], 'rundown_items.*.end_at' => ['present', 'nullable', 'string']];
    }
}
