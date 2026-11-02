<?php

namespace App\Concerns;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Models\Wedding;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;
use UnexpectedValueException;

/** @mixin FormRequest */
trait TaskValidationRules
{
    /** @return array<string, array<int, string|Exists|In>> */
    protected function taskRules(): array
    {
        $wedding = $this->route('wedding');
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'title' => [$presence, 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'due_date' => [$presence, 'required', 'date_format:Y-m-d'],
            'status' => [$presence, 'required', Rule::in(['todo', 'in_progress', 'completed', 'cancelled'])],
            'priority' => [$presence, 'required', Rule::in(['low', 'medium', 'high'])],
            'checklist_id' => ['bail', 'sometimes', 'nullable', function (string $attribute, mixed $value, Closure $fail): void {
                try {
                    (new ParseChecklistTaskIdentifier)->handle($value);
                } catch (\InvalidArgumentException) {
                    $fail(__('The selected checklist id is invalid.'));
                }
            }, Rule::exists('checklists', 'id')->where('wedding_id', $wedding instanceof Wedding ? $wedding->id : null)],
            'wedding_id' => ['prohibited'],
            'completed_at' => ['prohibited'],
            'event_id' => ['prohibited'],
        ];
    }

    /** @return array{title?: string, description?: string|null, due_date?: string, status?: string, priority?: string, checklist_id?: int|null} */
    public function taskData(): array
    {
        $data = [];
        foreach (['title', 'description', 'due_date', 'status', 'priority'] as $key) {
            if (! array_key_exists($key, $this->validated())) {
                continue;
            }
            $value = $this->validated($key);
            if (! is_string($value) && ! ($key === 'description' && $value === null)) {
                throw new UnexpectedValueException("The {$key} value has an invalid persistence type.");
            }
            $data[$key] = $value;
        }
        if (array_key_exists('checklist_id', $this->validated())) {
            $value = $this->validated('checklist_id');
            if ($value !== null && ! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                throw new UnexpectedValueException('The checklist_id value must be an integer or null.');
            }
            $data['checklist_id'] = $value === null ? null : (new ParseChecklistTaskIdentifier)->handle($value);
        }

        return $data;
    }
}
