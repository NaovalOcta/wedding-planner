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

            return ['attempt' => $intent->attempts, 'phone' => $guest->phone_normalized, 'key' => $intent->event_key, 'message' => $message,
                'cycle' => (string) $wedding->planning_cycle_version, 'guest_id' => $guest->id, 'wedding_id' => $wedding->id, 'owner_id' => $owner->id];
        }, 3);
        if ($claimed === null) {
            return;
        }
        if (DB::transactionLevel() !== 0) {
            throw new \LogicException('External delivery must run after the outermost transaction commits.');
        }
        if (! $this->revalidateForSend($id, $claimed)) {
            return;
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
            $wedding = Wedding::withTrashed()->lockForUpdate()->find($claimed['wedding_id']);
            $guest = Guest::query()->lockForUpdate()->find($claimed['guest_id']);
            $intent = GuestMessageDelivery::query()->whereKey($id)->where('state', 'processing')->where('attempts', $claimed['attempt'])->lockForUpdate()->first();
            if ($intent === null || $guest === null || $wedding === null || (string) $wedding->planning_cycle_version !== (string) $claimed['cycle']) {
                return;
            }
            $intent->forceFill(['state' => $state, 'provider_reference' => $reference, 'claimed_until' => null, 'accepted_at' => $state === 'accepted' ? now('UTC') : null]);
            if (! $intent->save()) {
                throw new \RuntimeException('Delivery outcome could not be saved.');
            }
        }, 3);
    }

    /**
     * Final enforceable check before the external provider call. Everything
     * here mirrors the claim-time lock order (User -> Wedding -> Membership
     * -> Guest -> intent) on short transactions; no network happens inside
     * this check. When the ledger row is gone (the cycle was reset) the work
     * is obsolete and this method quietly refuses to send; when the cycle
     * moved without the row being deleted it suppresses instead of sending.
     *
     * @param  array{attempt: int, phone: string, key: string, message: string, cycle: string, guest_id: int, wedding_id: int, owner_id: int}  $claimed
     */
    private function revalidateForSend(int $id, array $claimed): bool
    {
        return DB::transaction(function () use ($id, $claimed): bool {
            $owner = $claimed['owner_id'] === null ? null : User::query()->whereKey($claimed['owner_id'])->lockForUpdate()->first();
            $wedding = Wedding::withTrashed()->lockForUpdate()->find($claimed['wedding_id']);
            $owners = WeddingMember::query()->where('wedding_id', $claimed['wedding_id'])->where('role', 'owner')->orderBy('id')->lockForUpdate()->get();
            $guest = Guest::query()->lockForUpdate()->find($claimed['guest_id']);
            $intent = GuestMessageDelivery::query()->lockForUpdate()->find($id);
            if ($intent === null || $intent->state !== 'processing' || $intent->attempts !== $claimed['attempt']) {
                return false;
            }
            $valid = $wedding !== null && ! $wedding->trashed() && $guest !== null && $guest->wedding_id === $wedding->id && $guest->removed_at !== null
                && $guest->moderation_version === $intent->moderation_version && $guest->removal_reason_code === $intent->reason_code
                && $owner !== null && $owner->isEligibleForWeddingInvitation() && $owners->count() === 1 && $owners->first()->user_id === $owner->id
                && (string) $wedding->planning_cycle_version === (string) $claimed['cycle'];
            if (! $valid) {
                $intent->forceFill(['state' => 'suppressed', 'suppressed_at' => now('UTC'), 'claimed_until' => null]);
                if (! $intent->save()) {
                    throw new \RuntimeException('Delivery suppression could not be saved.');
                }

                return false;
            }

            return true;
        }, 3);
    }
}
