<?php

namespace App\Http\Requests\Appointments;

use App\Concerns\AppointmentQueryRules;
use App\Concerns\WeddingVendorQueryRules;
use App\Models\Appointment;
use App\Models\Wedding;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class IndexAppointmentRequest extends FormRequest
{
    use AppointmentQueryRules;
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
        return [...$this->vendorSelectorRules(), ...$this->appointmentQueryRules()];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return $this->appointmentFilters($this->validated());
    }

    protected function passedValidation(): void
    {
        if (($this->validated()['status'] ?? 'all') !== 'all' && $this->query->has('classification')) {
            $query = Arr::except($this->query(), ['classification', 'page']);
            throw new HttpResponseException(redirect()->to($this->url().($query === [] ? '' : '?'.http_build_query($query))));
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        $valid = Arr::except($this->only([...array_keys($this->rules())]), array_keys($validator->errors()->messages()));
        throw (new ValidationException($validator))->redirectTo($this->url().($valid === [] ? '' : '?'.http_build_query($valid)));
    }
}
