<?php

namespace App\Http\Requests\Checklists;

use App\Concerns\ChecklistValidationRules;
use App\Models\Checklist;
use Illuminate\Foundation\Http\FormRequest;

class UpdateChecklistRequest extends FormRequest
{
    use ChecklistValidationRules;

    public function authorize(): bool
    {
        $checklist = $this->route('checklist');

        return $checklist instanceof Checklist && (bool) $this->user()?->can('update', $checklist);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return $this->checklistRules();
    }
}
