<?php

namespace App\Http\Requests\Tasks;

use App\Concerns\TaskValidationRules;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;

class UpdateTaskRequest extends FormRequest
{
    use TaskValidationRules;

    public function authorize(): bool
    {
        $task = $this->route('task');

        return $task instanceof Task && (bool) $this->user()?->can('update', $task);
    }

    /** @return array<string, array<int, string|Exists|In>> */
    public function rules(): array
    {
        return $this->taskRules();
    }
}
