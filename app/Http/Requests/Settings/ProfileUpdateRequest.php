<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Normalize optional phone numbers before validation and persistence.
     */
    protected function prepareForValidation(): void
    {
        $phoneNumber = $this->input('phone_number');

        if (is_string($phoneNumber) && trim($phoneNumber) === '') {
            $this->merge(['phone_number' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->profileRules($this->user()->id);
    }
}
