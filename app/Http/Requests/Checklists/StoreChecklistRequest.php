<?php

namespace App\Http\Requests\Checklists;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Concerns\ChecklistValidationRules;
use App\Concerns\ExpectsPlanningCycle;
use App\Models\Checklist;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

class StoreChecklistRequest extends FormRequest
{
    use ChecklistValidationRules;
    use ExpectsPlanningCycle;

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

        return $wedding instanceof Wedding && (bool) $this->user()?->can('create', [Checklist::class, $wedding]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), ...$this->checklistRules()];
    }
}
