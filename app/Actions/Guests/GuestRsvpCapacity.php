<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class GuestRsvpCapacity
{
    public static function active(Guest $guest, ?Rsvp $response): bool
    {
        return $guest->removed_at === null && ! $guest->requires_reconfirmation && $guest->phone_normalized !== null && $guest->phone_verified_at !== null
            && $response !== null && $response->confirmed_at !== null && in_array($response->change_count, [0, 1], true)
            && in_array($response->attendance_status, ['hadir', 'tidak_hadir'], true) && $response->pax_confirmed !== null
            && ($response->attendance_status === 'hadir' ? ($response->pax_confirmed >= 1 && $response->pax_confirmed <= 5) : $response->pax_confirmed === 0);
    }

    public function validateSettings(Wedding $wedding): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Settings require the locked Wedding transaction.');
        }
        $guests = Guest::query()->where('wedding_id', $wedding->id)->orderBy('id')->lockForUpdate()->get();
        $responses = Rsvp::query()->whereIn('guest_id', $guests->modelKeys())->orderBy('id')->lockForUpdate()->get()->keyBy('guest_id');
        $used = 0;
        foreach ($guests as $guest) {
            $response = $responses->get($guest->id);
            if ($guest->removed_at !== null || $guest->requires_reconfirmation || $response === null) {
                continue;
            }
            if (! self::active($guest, $response) || ($response->attendance_status === 'hadir' && $response->pax_confirmed > $wedding->rsvp_max_pax)) {
                throw ValidationException::withMessages(['max_pax_per_rsvp' => 'Existing active responses are incompatible with these settings.']);
            }
            if ($response->attendance_status === 'hadir') {
                $used += $response->pax_confirmed;
            }
        }
        if ($wedding->rsvp_capacity_enabled && ($wedding->rsvp_capacity === null || $used > $wedding->rsvp_capacity)) {
            throw ValidationException::withMessages(['capacity' => 'Capacity cannot be below current occupancy.']);
        }
    }

    public function handle(Wedding $wedding, ?int $targetGuestId, string $attendance, int $pax): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Capacity validation requires the locked Wedding transaction.');
        }
        if ($wedding->rsvp_max_pax < 1 || $wedding->rsvp_max_pax > 5
            || ! in_array($attendance, ['hadir', 'tidak_hadir'], true)
            || ($attendance === 'hadir' ? ($pax < 1 || $pax > $wedding->rsvp_max_pax) : $pax !== 0)) {
            throw ValidationException::withMessages(['pax_confirmed' => 'The attendance and pax must satisfy the current Wedding limits.']);
        }
        if (! $wedding->rsvp_capacity_enabled) {
            return;
        }
        if ($wedding->rsvp_capacity === null) {
            throw ValidationException::withMessages(['pax_confirmed' => 'Wedding capacity requires review.']);
        }

        $guests = Guest::query()->where('wedding_id', $wedding->id)->orderBy('id')->lockForUpdate()->get();
        $responses = Rsvp::query()->whereIn('guest_id', $guests->modelKeys())->orderBy('id')->lockForUpdate()->get()->keyBy('guest_id');
        $used = 0;
        foreach ($guests as $guest) {
            $response = $responses->get($guest->id);
            if ($guest->removed_at !== null || $guest->requires_reconfirmation || $response === null) {
                continue;
            }
            if ($guest->phone_normalized === null || $guest->phone_verified_at === null
                || ! in_array($response->attendance_status, ['hadir', 'tidak_hadir'], true)
                || $response->pax_confirmed === null
                || ($response->attendance_status === 'hadir'
                    ? ($response->pax_confirmed < 1 || $response->pax_confirmed > $wedding->rsvp_max_pax)
                    : $response->pax_confirmed !== 0)) {
                throw ValidationException::withMessages(['pax_confirmed' => 'Existing response data requires review before capacity can be used.']);
            }
            if ($guest->id !== $targetGuestId && $response->attendance_status === 'hadir') {
                $used += $response->pax_confirmed;
            }
        }
        if ($used + $pax > $wedding->rsvp_capacity) {
            throw ValidationException::withMessages(['pax_confirmed' => 'There is insufficient capacity. Please contact the organizer.']);
        }
    }
}
