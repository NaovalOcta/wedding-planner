<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\User;
use App\Models\Wedding;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateGuestRsvpSettings
{
    public function __construct(private LockGuestAdministration $lock, private GuestRsvpCapacity $capacity, private RequireCurrentWeddingCycle $cycle) {}

    /** @param array<string, mixed> $input */
    public function handle(User $actor, Wedding $parent, array $input): Wedding
    {
        if (array_diff(array_keys($input), ['capacity', 'max_pax_per_rsvp', 'rsvp_deadline_days_before', 'expected_cycle']) !== []) {
            throw ValidationException::withMessages(['settings' => 'Invalid guest RSVP settings.']);
        }
        Validator::make($input, [
            'capacity' => ['required', 'integer', 'between:0,2147483647'],
            'max_pax_per_rsvp' => ['required', 'integer', 'between:1,5'],
            'rsvp_deadline_days_before' => ['required', 'integer', 'between:1,365'],
            'expected_cycle' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! RequireCurrentWeddingCycle::isValid($value)) {
                    $fail('The planning cycle is invalid.');
                }
            }],
        ])->validate();

        return DB::transaction(function () use ($actor, $parent, $input): Wedding {
            $wedding = $this->lock->handle($actor, $parent);
            $this->cycle->handle($wedding, $input['expected_cycle']);
            $capacity = (int) $input['capacity'];
            $enabled = $capacity > 0;
            $wedding->forceFill([
                'rsvp_max_pax' => (int) $input['max_pax_per_rsvp'],
                'rsvp_capacity_enabled' => $enabled,
                'rsvp_capacity' => $enabled ? $capacity : null,
                'rsvp_deadline_days_before' => (int) $input['rsvp_deadline_days_before'],
            ]);
            $this->capacity->validateSettings($wedding);
            if (! $wedding->save()) {
                throw new \RuntimeException('Guest RSVP settings could not be saved.');
            }

            return $wedding;
        }, 3);
    }
}
