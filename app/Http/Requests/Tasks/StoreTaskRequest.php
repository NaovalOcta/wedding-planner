<?php

namespace App\Http\Requests\Tasks;

use App\Concerns\TaskValidationRules;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;

class StoreTaskRequest extends FormRequest
{
    use TaskValidationRules;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('create', [Task::class, $wedding]);
    }

    /** @return array<string, array<int, string|Exists|In>> */
    public function rules(): array
    {
        return $this->taskRules();
    }
}
