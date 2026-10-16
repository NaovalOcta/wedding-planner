<?php

namespace App\Http\Requests\Weddings;

use App\Concerns\WeddingValidationRules;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;

class CompleteWeddingOnboardingRequest extends FormRequest
{
    use WeddingValidationRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('update', $wedding);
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
