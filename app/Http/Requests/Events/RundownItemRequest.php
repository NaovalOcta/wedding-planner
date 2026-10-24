<?php

namespace App\Http\Requests\Events;

class RundownItemRequest extends EventMutationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'activity_name' => ['sometimes', 'nullable', 'string', 'max:255']];
    }
}
