<?php

namespace App\Http\Requests\Weddings;

use App\Concerns\WeddingValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreWeddingRequest extends FormRequest
{
    use WeddingValidationRules;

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
        return $this->weddingRules();
    }
}
