<?php

namespace App\Http\Requests\Tasks;

use App\Concerns\ExpectsPlanningCycle;
use Illuminate\Foundation\Http\FormRequest;

class DeleteTaskRequest extends FormRequest
{
    use ExpectsPlanningCycle;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, string|array<int, mixed>|mixed>> */
    public function rules(): array
    {
        return $this->planningCycleRules();
    }
}
