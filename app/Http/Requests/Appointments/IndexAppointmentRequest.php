<?php

namespace App\Http\Requests\Appointments;

use App\Concerns\WeddingVendorQueryRules;
use App\Models\Appointment;
use App\Models\Wedding;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IndexAppointmentRequest extends FormRequest
{
    use WeddingVendorQueryRules;

    protected function prepareForValidation(): void
    {
        $this->replace($this->normalizeVendorQuery($this->query()));
    }

    public function authorize(): bool
    {
        return $this->route('wedding') instanceof Wedding && (bool) $this->user()?->can('viewAny', [Appointment::class, $this->route('wedding')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->vendorSelectorRules(), 'classification' => ['sometimes', Rule::in(['active', 'history'])], 'page' => ['sometimes', 'integer', 'between:1,1000000'], 'per_page' => ['sometimes', 'integer', Rule::in([15, 30, 50, 100])]];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return [...['classification' => 'active', 'page' => 1, 'per_page' => 15], ...$this->validated()];
    }

    protected function failedValidation(Validator $validator): void
    {
        $valid = Arr::except($this->only(['classification', 'page', 'per_page', 'vendor_q', 'vendor_page', 'vendor_per_page']), array_keys($validator->errors()->messages()));
        throw (new ValidationException($validator))->redirectTo(route('weddings.appointments.index', ['wedding' => $this->route('wedding'), ...$valid]));
    }
}
