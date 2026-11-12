<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;

class ProcessGuestRemovalDelivery
{
    public function __construct(private GuestRemovalTransport $transport, private GuestRemovalReasons $reasons) {}

    public function handle(int $id): void
    {
        $candidate = GuestMessageDelivery::query()->find($id);
        if ($candidate === null) {
            return;
        }
        $parent = Guest::query()->find($candidate->guest_id);
        if ($parent === null) {
            return;
        }
        $claimed = DB::transaction(function () use ($id, $parent): ?array {
            $ownerId = WeddingMember::query()->where('wedding_id', $parent->wedding_id)->where('role', 'owner')->value('user_id');
            $owner = $ownerId === null ? null : User::query()->whereKey($ownerId)->lockForUpdate()->first();
            $wedding = Wedding::withTrashed()->lockForUpdate()->find($parent->wedding_id);
            $owners = WeddingMember::query()->where('wedding_id', $parent->wedding_id)->where('role', 'owner')->orderBy('id')->lockForUpdate()->get();
            $guest = Guest::query()->lockForUpdate()->find($parent->id);
            $intent = GuestMessageDelivery::query()->lockForUpdate()->find($id);
            if ($intent === null || in_array($intent->state, ['accepted', 'delivered', 'simulated', 'suppressed'], true)) {
                return null;
            }
            $now = now('UTC');
            $valid = $wedding !== null && ! $wedding->trashed() && $guest !== null && $guest->wedding_id === $wedding->id && $guest->removed_at !== null
                && $guest->moderation_version === $intent->moderation_version && $guest->removal_reason_code === $intent->reason_code
                && $owner !== null && $owner->isEligibleForWeddingInvitation() && $owners->count() === 1 && $owners->first()->user_id === $owner->id;
            if (! $valid) {
                $intent->forceFill(['state' => 'suppressed', 'suppressed_at' => $now]);
                if (! $intent->save()) {
                    throw new \RuntimeException('Delivery suppression could not be saved.');
                }

return null;
            }
            if ($intent->state === 'processing') {
                if ($intent->claimed_until === null || $now->gte($intent->claimed_until)) {
                    $intent->forceFill(['state' => 'unknown', 'claimed_until' => null]);
                    if (! $intent->save()) {
                        throw new \RuntimeException('Unknown delivery state could not be saved.');
                    }
                }

                return null;
            }
            if ($intent->state === 'unknown') {
                return null;
            }
            if (! $this->transport->available() || ($this->transport->isSimulation() && ! app()->environment('testing'))) {
                $intent->state = 'not_configured';
                if (! $intent->save()) {
                    throw new \RuntimeException('Delivery state could not be saved.');
                }

return null;
            }
            if (! in_array($intent->state, ['pending', 'not_configured'], true) || ($intent->next_attempt_at !== null && $now->lt($intent->next_attempt_at))) {
                return null;
            }
            if ($guest->phone_normalized === null || $guest->phone_verified_at === null || $intent->template_version !== 'removal-v1') {
                $intent->state = 'failed';
                $intent->failed_at = $now;
                if (! $intent->save()) {
                    throw new \RuntimeException('Delivery failure could not be saved.');
                }

return null;
            }
            $message = $this->reasons->get($intent->reason_code)['message'];
            $intent->attempts++;
            $intent->state = 'processing';
            $intent->claimed_until = $now->addSeconds(60);
            if (! $intent->save()) {
                throw new \RuntimeException('Delivery claim could not be saved.');
            }

            return ['attempt' => $intent->attempts, 'phone' => $guest->phone_normalized, 'key' => $intent->event_key, 'message' => $message];
        }, 3);
        if ($claimed === null) {
            return;
        }
        if (DB::transactionLevel() !== 0) {
            throw new \LogicException('External delivery must run after the outermost transaction commits.');
        }
        $state = 'unknown';
        $reference = null;
        try {
            $reference = $this->transport->send($claimed['key'], $claimed['phone'], $claimed['message']);
            $state = $this->transport->isSimulation() ? 'simulated' : 'accepted';
        } catch (\Throwable) {
            // An uncertain acceptance must be reconciled by the future provider adapter before retry.
        }
        DB::transaction(function () use ($id, $claimed, $state, $reference): void {
            $intent = GuestMessageDelivery::query()->whereKey($id)->where('state', 'processing')->where('attempts', $claimed['attempt'])->lockForUpdate()->first();
            if ($intent === null) {
                return;
            }
            $intent->forceFill(['state' => $state, 'provider_reference' => $reference, 'claimed_until' => null, 'accepted_at' => $state === 'accepted' ? now('UTC') : null]);
            if (! $intent->save()) {
                throw new \RuntimeException('Delivery outcome could not be saved.');
            }
        }, 3);
    }
}
