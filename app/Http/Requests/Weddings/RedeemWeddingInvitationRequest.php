<?php

namespace App\Http\Requests\Weddings;

use App\Concerns\ExpectsPlanningCycle;
use Illuminate\Foundation\Http\FormRequest;
use UnexpectedValueException;

class RedeemWeddingInvitationRequest extends FormRequest
{
    use ExpectsPlanningCycle;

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
        return [...$this->planningCycleRules(),
            'code' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Get the validated invitation token.
     */
    public function invitationToken(): string
    {
        $token = $this->validated('code');

        if (! is_string($token)) {
            throw new UnexpectedValueException('The code value must be a string.');
        }

        return $token;
    }
}
