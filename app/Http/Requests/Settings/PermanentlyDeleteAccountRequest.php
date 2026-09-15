<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

class PermanentlyDeleteAccountRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isEligibleForPermanentDeletion() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'password' => ['nullable', 'string'],
            'confirm_permanent_deletion' => ['accepted'],
        ];
    }

    /**
     * Add capability-aware identity confirmation validation.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $user = $this->user();

            if ($user === null) {
                return;
            }

            if ($user->hasPasswordCapability()) {
                if (! Hash::check((string) $this->input('password'), (string) $user->password)) {
                    $validator->errors()->add('password', __('The password is incorrect.'));
                }

                return;
            }

            if ($this->session()->get('google_sensitive_confirmation_user_id') !== $user->id) {
                $validator->errors()->add('account', __('Google reauthentication is required.'));
            }
        }];
    }
}
