<?php

namespace App\Http\Requests\Tasks;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\TaskValidationRules;
use App\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;

class UpdateTaskRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use TaskValidationRules;

    public function authorize(): bool
    {
        foreach (['wedding', 'task'] as $key) {
            $bound = $this->route($key);
            if (! $bound instanceof Model) {
                return false;
            }
            try {
                (new ParseChecklistTaskIdentifier)->modelKey($bound);
            } catch (\InvalidArgumentException) {
                abort(404);
            }
        }
        $task = $this->route('task');

        return $task instanceof Task && (bool) $this->user()?->can('update', $task);
    }

    /** @return array<string, array<int, string|Exists|In>> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), ...$this->taskRules()];
    }
}
