<?php

namespace App\Actions\Guests;

use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateGuestCapacity
{
    public function __construct(private LockGuestAdministration $lock, private GuestRsvpCapacity $capacity) {}

    /** @param array<string, mixed> $input */
    public function handle(User $actor, Wedding $parent, array $input): Wedding
    {
        if (array_diff(array_keys($input), ['max_pax_per_rsvp', 'capacity_enabled', 'capacity']) !== [] || ! is_int($input['max_pax_per_rsvp'] ?? null)
            || ! is_bool($input['capacity_enabled'] ?? null) || (isset($input['capacity']) && ! is_int($input['capacity']))) {
            throw ValidationException::withMessages(['settings' => 'Invalid capacity settings.']);
        }
        Validator::make($input, ['max_pax_per_rsvp' => ['required', 'integer', 'between:1,5'], 'capacity_enabled' => ['required', 'boolean'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:2147483647', 'required_if:capacity_enabled,true']])->validate();

        return DB::transaction(function () use ($actor, $parent, $input): Wedding {
            $wedding = $this->lock->handle($actor, $parent);
            $wedding->forceFill(['rsvp_max_pax' => $input['max_pax_per_rsvp'], 'rsvp_capacity_enabled' => $input['capacity_enabled'], 'rsvp_capacity' => $input['capacity'] ?? null]);
            $this->capacity->validateSettings($wedding);
            if (! $wedding->save()) {
                throw new \RuntimeException('Capacity settings could not be saved.');
            }

            return $wedding;
        }, 3);
    }
}
