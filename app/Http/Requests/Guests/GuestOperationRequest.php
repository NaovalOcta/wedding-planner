<?php

namespace App\Http\Requests\Guests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class GuestOperationRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    abstract public function rules(): array;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->validationData()), [...array_keys($this->rules()), '_token', '_method']) !== []) {
                $validator->errors()->add('request', 'Unsupported input fields.');
            }
        }];
    }
}
