<?php

namespace App\Http\Requests\Appointments;

use App\Concerns\AppointmentValidationRules;
use App\Concerns\ExpectsPlanningCycle;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAppointmentRequest extends FormRequest
{
    use AppointmentValidationRules;
    use ExpectsPlanningCycle;

    public function authorize(): bool
    {
        return (bool) ($this->user()?->can('update', $this->route('appointment')));
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->normalizeAppointmentInput($this->validationData()));
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->isJson() ? $this->json()->all() : $this->request->all();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), ...$this->appointmentRules(true)];
    }
}
