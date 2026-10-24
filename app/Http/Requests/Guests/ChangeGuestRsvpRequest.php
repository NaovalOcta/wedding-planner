<?php

namespace App\Http\Requests\Guests;

use Illuminate\Contracts\Validation\ValidationRule;

class ChangeGuestRsvpRequest extends GuestOperationRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'challenge_id' => ['required', 'uuid'],
            'operation_id' => ['required', 'uuid'],
            'attendance_status' => ['required', 'in:hadir,tidak_hadir'],
            'pax_confirmed' => ['required', 'integer', 'min:0', 'max:5'],
        ];
    }
}
