<?php

namespace App\Http\Requests\Weddings;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\Wedding;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class ResetWeddingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('reset', $wedding);
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->isJson() ? $this->json()->all() : $this->request->all();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'confirmation' => ['required', 'string', 'in:RESET'],
            'expected_cycle' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! RequireCurrentWeddingCycle::isValid($value)) {
                    $fail('The planning cycle is invalid.');
                }
            }],
        ];
    }
}
