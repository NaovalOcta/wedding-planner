<?php

namespace App\Concerns;

use Illuminate\Foundation\Http\FormRequest;
use UnexpectedValueException;

/** @mixin FormRequest */
trait ChecklistValidationRules
{
    /** @return array<string, array<int, string>> */
    protected function checklistRules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'title' => [$presence, 'required', 'string', 'max:255'],
            'description' => [$presence, 'required', 'string'],
            'wedding_id' => ['prohibited'],
        ];
    }

    /** @return array{title?: string, description?: string} */
    public function checklistData(): array
    {
        $data = [];
        foreach (['title', 'description'] as $key) {
            if (array_key_exists($key, $this->validated())) {
                $value = $this->validated($key);
                if (! is_string($value)) {
                    throw new UnexpectedValueException("The {$key} value must be a string.");
                }
                $data[$key] = $value;
            }
        }

        return $data;
    }
}
