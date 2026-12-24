<?php

namespace App\Http\Requests;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Concerns\ExpectsPlanningCycle;
use App\Models\Wedding;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use UnexpectedValueException;

class BulkDeleteChecklistsRequest extends FormRequest
{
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

        return $wedding instanceof Wedding && (bool) $this->user()?->can('update', $wedding);
    }

    /** @return array<string, array<int, string|Exists>> */
    public function rules(): array
    {
        $wedding = $this->route('wedding');

        return [...$this->planningCycleRules(),
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['bail', 'required', 'distinct', function (string $attribute, mixed $value, Closure $fail): void {
                try {
                    (new ParseChecklistTaskIdentifier)->handle($value);
                } catch (\InvalidArgumentException) {
                    $fail(__('The selected resource is invalid.'));
                }
            }, Rule::exists('checklists', 'id')->where('wedding_id', $wedding instanceof Wedding ? $wedding->id : null)],
        ];
    }

    /** @return list<int> */
    public function resourceIds(): array
    {
        $values = $this->validated('ids');
        if (! is_array($values)) {
            throw new UnexpectedValueException('The resource selection must be an array.');
        }
        $ids = [];
        foreach ($values as $value) {
            if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                throw new UnexpectedValueException('Resource identifiers must be integers.');
            }
            $ids[] = (new ParseChecklistTaskIdentifier)->handle($value);
        }

        return $ids;
    }
}
