<?php

namespace App\Http\Requests\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UpdateGuestRsvpSettingsRequest extends GuestOperationRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->isJson() ? $this->json()->all() : $this->request->all();
    }

    /** @return array<string,ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'capacity' => ['required', 'integer', 'between:0,2147483647'],
            'max_pax_per_rsvp' => ['required', 'integer', 'between:1,5'],
            'rsvp_deadline_days_before' => ['required', 'integer', 'between:1,365'],
            'expected_cycle' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! RequireCurrentWeddingCycle::isValid($value)) {
                    $fail('The planning cycle is invalid.');
                }
            }],
        ];
    }
}
