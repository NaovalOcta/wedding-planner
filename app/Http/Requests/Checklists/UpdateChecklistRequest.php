<?php

namespace App\Http\Requests\Checklists;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Concerns\ChecklistValidationRules;
use App\Concerns\ExpectsPlanningCycle;
use App\Models\Checklist;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

class UpdateChecklistRequest extends FormRequest
{
    use ChecklistValidationRules;
    use ExpectsPlanningCycle;

    public function authorize(): bool
    {
        foreach (['wedding', 'checklist'] as $key) {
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
        $checklist = $this->route('checklist');

        return $checklist instanceof Checklist && (bool) $this->user()?->can('update', $checklist);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), ...$this->checklistRules()];
    }
}
