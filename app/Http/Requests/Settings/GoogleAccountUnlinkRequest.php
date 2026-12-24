<?php

namespace App\Http\Requests\Settings;

use App\Actions\Weddings\ResolveNavigationContext;
use App\Concerns\PasswordValidationRules;
use App\Enums\AccountStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GoogleAccountUnlinkRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Keep a validation failure on the authorized Security context instead of
     * an arbitrary Referer.
     */
    protected function getRedirectUrl(): string
    {
        return route('security.edit', app(ResolveNavigationContext::class)->securityReturnQuery($this));
    }

    /**
     * Determine if the user may start a Google account Unlink operation.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->account_status === AccountStatus::Active
            && $user->hasVerifiedEmail()
            && $user->hasPasswordCapability();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'current_password' => $this->currentPasswordRules(),
        ];
    }
}
