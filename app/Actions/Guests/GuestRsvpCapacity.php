<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\Wedding;
use Carbon\CarbonInterface;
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

    /**
     * One predicate for both reads and admission: confirmed (hadir, structurally valid, bound 5)
     * plus unconsumed future-expiry reservations. Malformed rows are flagged, never normalized.
     *
     * @return array{confirmed: int, reserved: int, review: bool}
     */
    public function occupancy(Wedding $wedding, CarbonInterface $now): array
    {
        $guests = Guest::query()->where('wedding_id', $wedding->id)->orderBy('id')->lockForUpdate()->get();
        $responses = Rsvp::query()->whereIn('guest_id', $guests->modelKeys())->orderBy('id')->lockForUpdate()->get()->keyBy('guest_id');
        $confirmed = 0;
        $reserved = 0;
        $review = false;
        foreach ($guests as $guest) {
            $response = $responses->get($guest->id);
            if ($guest->removed_at !== null) {
                continue;
            }
            if ($guest->requires_reconfirmation) {
                $pax = $this->reservationPax($guest, $now);
                if ($pax === -1) {
                    $review = true;
                } elseif ($pax > 0) {
                    $reserved += $pax;
                }

                continue;
            }
            if ($response === null) {
                continue;
            }
            $pax = $this->confirmedPax($guest, $response);
            if ($pax === -1) {
                $review = true;
            } else {
                $confirmed += $pax;
            }
        }

        return ['confirmed' => $confirmed, 'reserved' => $reserved, 'review' => $review];
    }

    /**
     * The target's own currently reserved pax, or 0 when not pending or not provable.
     */
    public function reservedContribution(Wedding $wedding, int $guestId, CarbonInterface $now): int
    {
        $guest = Guest::query()->where('wedding_id', $wedding->id)->lockForUpdate()->find($guestId);
        if ($guest === null) {
            return 0;
        }

        return max(0, $this->reservationPax($guest, $now));
    }

    public function validateSettings(Wedding $wedding): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Settings require the locked Wedding transaction.');
        }
        $now = now('UTC');
        $occupancy = $this->occupancy($wedding, $now);
        if ($occupancy['review']) {
            throw ValidationException::withMessages(['max_pax_per_rsvp' => 'Existing response data requires review before these settings can be used.']);
        }
        if ($wedding->rsvp_capacity_enabled && ($wedding->rsvp_capacity === null || $wedding->rsvp_capacity < $occupancy['confirmed'] + $occupancy['reserved'])) {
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
        $now = now('UTC');
        $occupancy = $this->occupancy($wedding, $now);
        if ($occupancy['review']) {
            throw ValidationException::withMessages(['pax_confirmed' => 'Existing response data requires review before capacity can be used.']);
        }
        $own = 0;
        if ($targetGuestId !== null) {
            $own += $this->confirmedContribution($wedding, $targetGuestId) + $this->reservedContribution($wedding, $targetGuestId, $now);
        }
        if (! $wedding->rsvp_capacity_enabled) {
            return;
        }
        if ($wedding->rsvp_capacity === null) {
            throw ValidationException::withMessages(['pax_confirmed' => 'Wedding capacity requires review.']);
        }
        if ($wedding->rsvp_capacity < $occupancy['confirmed'] + $occupancy['reserved'] - $own + $pax) {
            throw ValidationException::withMessages(['pax_confirmed' => 'There is insufficient capacity. Please contact the organizer.']);
        }
    }

    /**
     * The target's own confirmed pax under the unoccupied-by-others formula, 0 when not a contributor.
     */
    private function confirmedContribution(Wedding $wedding, int $guestId): int
    {
        $guest = Guest::query()->where('wedding_id', $wedding->id)->lockForUpdate()->find($guestId);
        if ($guest === null) {
            return 0;
        }
        $response = Rsvp::query()->where('guest_id', $guest->id)->lockForUpdate()->first();
        if ($response === null) {
            return 0;
        }
        $pax = $this->confirmedPax($guest, $response);

        return max(0, $pax);
    }

    private function confirmedPax(Guest $guest, Rsvp $response): int
    {
        if ($guest->requires_reconfirmation || $response->confirmed_at === null || ! in_array($response->change_count, [0, 1], true)
            || ! in_array($response->attendance_status, ['hadir', 'tidak_hadir'], true) || $response->pax_confirmed === null
            || ($response->attendance_status === 'hadir' ? ($response->pax_confirmed < 1 || $response->pax_confirmed > 5) : $response->pax_confirmed !== 0)
            || $guest->phone_normalized === null || $guest->phone_verified_at === null) {
            return $guest->requires_reconfirmation ? 0 : -1;
        }

        return $response->attendance_status === 'hadir' ? $response->pax_confirmed : 0;
    }

    /**
     * The target's valid pending reservation pax; 0 for expired, consumed, legacy unallocated or
     * legacy null-pax reservations; -1 for malformed rows (half grants or out-of-bound pax).
     */
    private function reservationPax(Guest $guest, CarbonInterface $now): int
    {
        if ($guest->reconfirmation_consumed_at !== null) {
            return 0;
        }
        if ($guest->reconfirmation_issued_at === null && $guest->reconfirmation_expires_at === null && $guest->reconfirmation_reserved_pax === null) {
            // Legacy unallocated pending: waiting for confirmation without a grant is not a reservation.
            return 0;
        }
        $expires = $guest->reconfirmation_expires_at;
        if ($expires === null || $guest->reconfirmation_issued_at === null
            || ($guest->phone_normalized === null || $guest->phone_verified_at === null)) {
            return -1;
        }
        if ($now->gte($expires)) {
            return 0;
        }
        $pax = $guest->reconfirmation_reserved_pax;
        if ($pax === null) {
            return 0;
        }
        if ($pax < 1 || $pax > 5) {
            return -1;
        }

        return $pax;
    }
}
