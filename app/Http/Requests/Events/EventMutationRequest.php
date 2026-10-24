<?php

namespace App\Http\Requests\Events;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;

class EventMutationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', [Event::class, $this->route('wedding')]) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['expected_version' => ['required', 'integer', 'min:0'], 'acknowledged_warning_fingerprint' => ['nullable', 'string', 'size:64'],
            'title' => ['sometimes', 'nullable', 'string', 'max:255'], 'description' => ['sometimes', 'nullable', 'string'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'], 'start_at' => ['sometimes', 'nullable', 'string'], 'end_at' => ['sometimes', 'nullable', 'string'],
            'cancellation_reason' => ['sometimes', 'nullable', 'string'], 'confirmed' => ['sometimes', 'accepted'], 'intent' => ['sometimes', 'in:draft,schedule'],
            'wedding_id' => ['prohibited'], 'event_id' => ['prohibited'], 'status' => ['prohibited'], 'deleted_at' => ['prohibited'], 'lock_version' => ['prohibited'], 'role' => ['prohibited'], 'permissions' => ['prohibited']];
    }
}
