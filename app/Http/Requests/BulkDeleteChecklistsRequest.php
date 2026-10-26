<?php

namespace App\Http\Requests;

use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use UnexpectedValueException;

class BulkDeleteChecklistsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('update', $wedding);
    }

    /** @return array<string, array<int, string|Exists>> */
    public function rules(): array
    {
        $wedding = $this->route('wedding');

        return [
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct', Rule::exists('checklists', 'id')->where('wedding_id', $wedding instanceof Wedding ? $wedding->id : null)],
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
            $ids[] = (int) $value;
        }

        return $ids;
    }
}
