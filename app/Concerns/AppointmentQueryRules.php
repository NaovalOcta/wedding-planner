<?php

namespace App\Concerns;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

trait AppointmentQueryRules
{
    /** @return array<string, mixed> */
    protected function appointmentQueryRules(): array
    {
        return ['classification' => ['sometimes', Rule::in(['active', 'history'])],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(['all', 'upcoming', 'ongoing', 'completed', 'cancelled'])],
            'sort' => ['sometimes', Rule::in(['default', 'title', 'created_at', 'appointment_date', 'duration'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'integer', Rule::in([15, 30, 50, 100])]];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    protected function appointmentFilters(array $input): array
    {
        $valid = Arr::only($input, array_keys($this->appointmentQueryRules()));
        if (is_string($valid['q'] ?? null)) {
            $valid['q'] = trim($valid['q']);
        }
        $validator = Validator::make($valid, $this->appointmentQueryRules());
        $valid = Arr::except($valid, array_keys($validator->errors()->messages()));
        $filters = [...['classification' => 'active', 'q' => '', 'status' => 'all', 'sort' => 'default', 'direction' => 'asc', 'page' => 1, 'per_page' => 15], ...$valid];
        $filters['q'] ??= '';
        $filters['page'] = (int) $filters['page'];
        $filters['per_page'] = (int) $filters['per_page'];
        if ($filters['status'] !== 'all') {
            $filters['classification'] = null;
        }
        if ($filters['sort'] === 'default') {
            $filters['direction'] = 'asc';
        }

        return $filters;
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    protected function appointmentReturnQuery(array $input): array
    {
        return array_filter(Arr::only($this->appointmentFilters($input), array_keys($input)), fn (mixed $value): bool => $value !== null);
    }
}
