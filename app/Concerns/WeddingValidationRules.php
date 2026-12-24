<?php

namespace App\Concerns;

use Illuminate\Foundation\Http\FormRequest;
use UnexpectedValueException;

/**
 * @mixin FormRequest
 */
trait WeddingValidationRules
{
    /**
     * Get the validation rules used to validate Wedding attributes.
     *
     * @return array<string, array<int, string>>
     */
    protected function weddingRules(): array
    {
        return [
            'wedding_name' => ['required', 'string', 'max:255'],
            'bride_name' => ['required', 'string', 'max:255'],
            'groom_name' => ['required', 'string', 'max:255'],
            'wedding_date' => ['required', 'date_format:Y-m-d'],
            'wedding_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:wedding_date'],
            'description' => ['nullable', 'string'],
            'initial_guest_count' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'venue' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Get the validated Wedding attributes in their persistence types.
     *
     * @return array{wedding_name: string, bride_name: string, groom_name: string, wedding_date: string, wedding_end_date: string, description: string|null, initial_guest_count: int|null, venue: string, address: string, city: string}
     */
    public function weddingData(): array
    {
        return [
            'wedding_name' => $this->validatedString('wedding_name'),
            'bride_name' => $this->validatedString('bride_name'),
            'groom_name' => $this->validatedString('groom_name'),
            'wedding_date' => $this->validatedString('wedding_date'),
            'wedding_end_date' => $this->validatedString('wedding_end_date'),
            'description' => $this->validatedNullableString('description'),
            'initial_guest_count' => $this->validatedNullableInteger('initial_guest_count'),
            'venue' => $this->validatedString('venue'),
            'address' => $this->validatedString('address'),
            'city' => $this->validatedString('city'),
        ];
    }

    protected function validatedString(string $key): string
    {
        $value = $this->validated($key);

        if (! is_string($value)) {
            throw new UnexpectedValueException("The {$key} value must be a string.");
        }

        return $value;
    }

    protected function validatedNullableString(string $key): ?string
    {
        $value = $this->validated($key);

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new UnexpectedValueException("The {$key} value must be a string or null.");
        }

        return $value;
    }

    protected function validatedNullableInteger(string $key): ?int
    {
        $value = $this->validated($key);

        if ($value === null) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        throw new UnexpectedValueException("The {$key} value must be an integer or null.");
    }
}
