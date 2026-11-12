<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OverrideGuestRsvp
{
    public function __construct(private LockGuestAdministration $lock, private GuestRsvpCapacity $capacity) {}

    /** @param array<string,mixed> $input */
    public function handle(User $actor, Wedding $parent, Guest $target, array $input): Rsvp
    {
        if (array_diff(array_keys($input), ['attendance_status', 'pax_confirmed']) !== [] || ! is_string($input['attendance_status'] ?? null) || ! is_int($input['pax_confirmed'] ?? null)) {
            throw ValidationException::withMessages(['rsvp' => 'Invalid override.']);
        }

        return DB::transaction(function () use ($actor, $parent, $target, $input): Rsvp {
            $wedding = $this->lock->handle($actor, $parent);
            $guest = Guest::query()->where('wedding_id', $wedding->id)->lockForUpdate()->findOrFail($target->id);
            $response = Rsvp::query()->where('guest_id', $guest->id)->lockForUpdate()->first();
            if ($guest->removed_at !== null || $guest->requires_reconfirmation || $guest->phone_verified_at === null || $guest->phone_normalized === null
                || $response === null || ! in_array($response->change_count, [0, 1], true) || $response->confirmed_at === null || $response->pax_confirmed === null
                || ! in_array($response->attendance_status, ['hadir', 'tidak_hadir'], true)) {
                throw ValidationException::withMessages(['rsvp' => 'Only an eligible existing response may be overridden.']);
            }
            $this->capacity->handle($wedding, $guest->id, $input['attendance_status'], $input['pax_confirmed']);
            if ($response->attendance_status !== $input['attendance_status'] || $response->pax_confirmed !== $input['pax_confirmed']) {
                $response->forceFill(['attendance_status' => $input['attendance_status'], 'pax_confirmed' => $input['pax_confirmed'], 'confirmed_at' => now('UTC')]);
                if (! $response->save()) {
                    throw new \RuntimeException('Override could not be saved.');
                }
            }

            return $response;
        }, 3);
    }
}
