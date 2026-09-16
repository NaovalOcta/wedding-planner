<?php

namespace App\Http\Requests\Weddings;

use Illuminate\Foundation\Http\FormRequest;
use UnexpectedValueException;

class StoreWeddingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'wedding_name' => ['required', 'string', 'max:255'],
            'bride_name' => ['required', 'string', 'max:255'],
            'groom_name' => ['required', 'string', 'max:255'],
            'wedding_date' => ['required', 'date_format:Y-m-d'],
            'wedding_time' => ['required', 'date_format:H:i:s'],
            'description' => ['nullable', 'string'],
            'initial_guest_count' => ['nullable', 'integer', 'min:0'],
            'venue' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Get the validated Wedding attributes in their persistence types.
     *
     * @return array{wedding_name: string, bride_name: string, groom_name: string, wedding_date: string, wedding_time: string, description: string|null, initial_guest_count: int|null, venue: string, address: string, city: string}
     */
    public function weddingData(): array
    {
        return [
            'wedding_name' => $this->validatedString('wedding_name'),
            'bride_name' => $this->validatedString('bride_name'),
            'groom_name' => $this->validatedString('groom_name'),
            'wedding_date' => $this->validatedString('wedding_date'),
            'wedding_time' => $this->validatedString('wedding_time'),
            'description' => $this->validatedNullableString('description'),
            'initial_guest_count' => $this->validatedNullableInteger('initial_guest_count'),
            'venue' => $this->validatedString('venue'),
            'address' => $this->validatedString('address'),
            'city' => $this->validatedString('city'),
        ];
    }

    private function validatedString(string $key): string
    {
        $value = $this->validated($key);

        if (! is_string($value)) {
            throw new UnexpectedValueException("The {$key} value must be a string.");
        }

        return $value;
    }

    private function validatedNullableString(string $key): ?string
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

    private function validatedNullableInteger(string $key): ?int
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
