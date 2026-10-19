<?php

namespace App\Http\Requests\Appointments;

use App\Concerns\AppointmentValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAppointmentRequest extends FormRequest
{
    use AppointmentValidationRules;

    public function authorize(): bool
    {
        return (bool) ($this->user()?->can('update', $this->route('appointment')));
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->normalizeAppointmentInput($this->all()));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->appointmentRules(true);
    }
}
