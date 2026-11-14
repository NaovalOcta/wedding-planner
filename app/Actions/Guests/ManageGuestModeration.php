<?php

namespace App\Actions\Guests;

use App\Jobs\DeliverGuestRemoval;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageGuestModeration
{
    public function __construct(private LockGuestAdministration $lock, private GuestReconfirmationGrant $grant, private GuestRemovalReasons $reasons, private GuestRsvpCapacity $capacity) {}

    public function handle(User $actor, Wedding $parent, Guest $target, string $operation, ?string $reason = null): Guest
    {
        if (! in_array($operation, ['remove', 'restore', 'reissue'], true) || ($operation !== 'remove' && $reason !== null)) {
            throw ValidationException::withMessages(['operation' => 'Unsupported moderation operation.']);
        }
        if ($operation === 'remove') {
            $this->reasons->get($reason ?? '');
        }

        return DB::transaction(function () use ($actor, $parent, $target, $operation, $reason): Guest {
            $wedding = $this->lock->handle($actor, $parent);
            $challenges = PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->orderBy('id')->lockForUpdate()->get();
            $guest = Guest::query()->where('wedding_id', $wedding->id)->lockForUpdate()->findOrFail($target->id);
            $now = now('UTC');
            if ($operation === 'remove' && $guest->removed_at !== null) {
                if ($guest->removal_reason_code !== $reason) {
                    throw ValidationException::withMessages(['reason_code' => 'The removal reason cannot be changed.']);
                }

                return $guest;
            }
            if ($operation === 'restore' && $guest->removed_at === null) {
                return $guest;
            }
            if ($operation === 'reissue') {
                if ($guest->removed_at !== null || ! $guest->requires_reconfirmation || $guest->reconfirmation_consumed_at !== null
                    || $guest->reconfirmation_expires_at === null || $now->lt($guest->reconfirmation_expires_at)) {
                    throw ValidationException::withMessages(['reconfirmation' => 'Only an expired pending grant may be reissued.']);
                }
                $this->admitReservation($wedding, $guest);
                $this->grant->issue($wedding, $guest, $now);
            } else {
                $guest->moderation_version++;
                if ($operation === 'remove') {
                    $guest->removed_at = $now;
                    $guest->removal_reason_code = $reason;
                } else {
                    $this->admitReservation($wedding, $guest);
                    $guest->removed_at = null;
                    $guest->requires_reconfirmation = true;
                    $this->grant->issue($wedding, $guest, $now);
                }
            }
            if (! $guest->save()) {
                throw new \RuntimeException('Moderation could not be saved.');
            }
            foreach ($challenges as $challenge) {
                if ($challenge->phone_normalized === $guest->phone_normalized && $challenge->invalidated_at === null) {
                    $challenge->invalidated_at = $now;
                    if (! $challenge->save()) {
                        throw new \RuntimeException('Old Guest authority could not be invalidated.');
                    }
                }
            }
            GuestMessageDelivery::query()->where('guest_id', $guest->id)->where('moderation_version', '!=', $guest->moderation_version)
                ->whereIn('state', ['pending', 'not_configured', 'failed', 'unknown'])->update(['state' => 'suppressed', 'suppressed_at' => $now]);
            if ($operation === 'remove') {
                $intent = new GuestMessageDelivery;
                $intent->forceFill(['guest_id' => $guest->id, 'moderation_version' => $guest->moderation_version, 'reason_code' => $reason,
                    'template_version' => 'removal-v1', 'event_key' => (string) Str::uuid(), 'state' => 'pending', 'attempts' => 0, 'created_at' => $now]);
                if (! $intent->save()) {
                    throw new \RuntimeException('Required removal intent could not be saved.');
                }
                DB::afterCommit(function () use ($intent): void {
                    try {
                        DeliverGuestRemoval::dispatch($intent->id)->afterCommit();
                    } catch (\Throwable) {
                        // The committed intent remains recoverable by guests:dispatch-removals.
                    }
                });
            }

            return $guest;
        }, 3);
    }

    private function admitReservation(Wedding $wedding, Guest $guest): void
    {
        $reserve = $this->historicalHadirPax($guest);
        if ($wedding->rsvp_capacity_enabled) {
            if ($wedding->rsvp_capacity === null) {
                throw ValidationException::withMessages(['pax_confirmed' => 'Wedding capacity requires review.']);
            }
            $occupancy = $this->capacity->occupancy($wedding, now('UTC'));
            if ($occupancy['review']) {
                throw ValidationException::withMessages(['pax_confirmed' => 'Existing response data requires review before capacity can be used.']);
            }
            if ($wedding->rsvp_capacity < $occupancy['confirmed'] + $occupancy['reserved'] + $reserve) {
                throw ValidationException::withMessages(['pax_confirmed' => 'There is insufficient capacity. Please contact the organizer.']);
            }
        }
        $guest->reconfirmation_reserved_pax = $reserve;
    }

    private function historicalHadirPax(Guest $guest): int
    {
        $response = Rsvp::query()->where('guest_id', $guest->id)->lockForUpdate()->first();
        if ($response !== null && $response->confirmed_at !== null && $response->attendance_status === 'hadir'
            && in_array($response->change_count, [0, 1], true)
            && is_int($response->pax_confirmed) && $response->pax_confirmed >= 1 && $response->pax_confirmed <= 5) {
            return $response->pax_confirmed;
        }

        return 1;
    }
}
