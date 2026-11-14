<?php

namespace App\Http\Requests\Appointments;

use App\Concerns\AppointmentValidationRules;
use App\Concerns\ExpectsPlanningCycle;
use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;

class StoreAppointmentRequest extends FormRequest
{
    use AppointmentValidationRules;
    use ExpectsPlanningCycle;

    public function authorize(): bool
    {
        return (bool) ($this->user()?->can('create', [Appointment::class, $this->route('wedding')]));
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
        return [...$this->planningCycleRules(), ...$this->appointmentRules(false)];
    }
}
