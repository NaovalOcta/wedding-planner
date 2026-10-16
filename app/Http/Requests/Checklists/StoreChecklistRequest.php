<?php

namespace App\Http\Requests\Checklists;

use App\Concerns\ChecklistValidationRules;
use App\Models\Checklist;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;

class StoreChecklistRequest extends FormRequest
{
    use ChecklistValidationRules;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('create', [Checklist::class, $wedding]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return $this->checklistRules();
    }
}
