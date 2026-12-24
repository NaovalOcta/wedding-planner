<?php

namespace App\Http\Requests\Events;

class StoreEventRequest extends EventMutationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'expected_version' => ['prohibited']];
    }
}
