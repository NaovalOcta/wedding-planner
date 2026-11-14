<?php

namespace App\Http\Requests\Guests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Validator;

/**
 * Export authorization and filter validation. Export is Owner-only and read-only;
 * it deliberately accepts no pagination input and rechecks authorization at download.
 */
class ExportGuestsRequest extends GuestOperationRequest
{
    public const MAX_FILTERS = ['search', 'state', 'sort', 'direction'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->query();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'in:active,hadir,tidak_hadir,without_rsvp,removed,pending'],
            'sort' => ['nullable', 'in:name,created_at,id'],
            'direction' => ['nullable', 'in:asc,desc'],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->validationData()), self::MAX_FILTERS) !== []) {
                $validator->errors()->add('filters', 'Unsupported filter.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function exportFilters(): array
    {
        $validated = $this->validated();

        /** @var array<string, mixed> $filters */
        $filters = array_intersect_key($validated, array_flip(self::MAX_FILTERS));

        return $filters;
    }
}
