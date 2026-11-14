<?php

namespace App\Http\Requests\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class GuestManagementRequest extends GuestOperationRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->isMethod('GET') ? $this->all() : ($this->isJson() ? $this->json()->all() : $this->request->all());
    }

    /** @return array<string,ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $rules = match ($this->route()?->getActionMethod()) {
            'index','show' => ['search' => ['nullable', 'string', 'max:255'], 'state' => ['nullable', 'in:active,hadir,tidak_hadir,without_rsvp,removed,pending'],
                'sort' => ['nullable', 'in:name,created_at,id'], 'direction' => ['nullable', 'in:asc,desc'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']],
            'name' => ['name' => ['required', 'string', 'max:255']],
            'override' => ['attendance_status' => ['required', 'in:hadir,tidak_hadir'], 'pax_confirmed' => ['required', 'integer', 'between:0,5']],
            'capacity' => ['max_pax_per_rsvp' => ['required', 'integer', 'between:1,5'], 'capacity_enabled' => ['required', 'boolean'], 'capacity' => ['nullable', 'integer', 'between:1,2147483647', 'required_if:capacity_enabled,true']],
            'preview','remove' => ['reason_code' => ['required', 'in:NOT_RECOGNIZED,UNCLEAR_IDENTITY,DUPLICATE_ENTRY,ADMIN_CORRECTION']],
            default => [],
        };

        if (! in_array($this->route()?->getActionMethod(), ['index', 'show'], true)) {
            $rules['expected_cycle'] = ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! RequireCurrentWeddingCycle::isValid($value)) {
                    $fail('The planning cycle is invalid.');
                }
            }];
        }

        return $rules;
    }
}
