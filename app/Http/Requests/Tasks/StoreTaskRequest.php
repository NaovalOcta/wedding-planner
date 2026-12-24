<?php

namespace App\Http\Requests\Tasks;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\TaskValidationRules;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;

class StoreTaskRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use TaskValidationRules;

    public function authorize(): bool
    {
        foreach (['wedding'] as $key) {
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
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('create', [Task::class, $wedding]);
    }

    /** @return array<string, array<int, string|Exists|In>> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), ...$this->taskRules()];
    }
}
