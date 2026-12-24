<?php

namespace App\Http\Requests\Events;

use App\Actions\Events\ResolveEventListReturn;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;

class IndexEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', [Event::class, $this->route('wedding')]) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ResolveEventListReturn::rules();
    }
}
