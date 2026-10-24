<?php

namespace App\Actions\Guests;

use App\Jobs\DeliverGuestRemoval;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageGuestModeration
{
    public function __construct(private LockGuestAdministration $lock, private GuestReconfirmationGrant $grant, private GuestRemovalReasons $reasons) {}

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
                $this->grant->issue($wedding, $guest, $now);
            } else {
                $guest->moderation_version++;
                if ($operation === 'remove') {
                    $guest->removed_at = $now;
                    $guest->removal_reason_code = $reason;
                } else {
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
}
