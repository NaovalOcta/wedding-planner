<?php

namespace App\Http\Requests\Weddings;

use App\Concerns\ExpectsPlanningCycle;
use Illuminate\Foundation\Http\FormRequest;
use UnexpectedValueException;

class StoreWeddingInvitationRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * Get the normalized invitation email address.
     */
    public function invitationEmail(): string
    {
        $email = $this->validated('email');

        if (! is_string($email)) {
            throw new UnexpectedValueException('The email value must be a string.');
        }

        return mb_strtolower(trim($email));
    }
}
