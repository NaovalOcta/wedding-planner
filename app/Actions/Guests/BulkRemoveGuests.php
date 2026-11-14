<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\Guest;
use App\Models\PhoneVerificationChallenge;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Atomic bulk removal of up to 50 guests, reusing the single moderation remove primitive.
 *
 * Every target is validated under the Wedding root lock before any change: the whole batch
 * commits, or nothing does. Retry safety is anchored on the moderation version each client
 * rendered, not on the removal reason: an exact retry (guest still removed, reason identical,
 * version exactly one step ahead) is a no-op; anything else newer is a conflict.
 */
class BulkRemoveGuests
{
    public function __construct(private LockGuestAdministration $lock, private ManageGuestModeration $moderation, private GuestRemovalReasons $reasons) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{removed: int, already_removed: int}
     */
    public function handle(User $actor, Wedding $parent, array $input): array
    {
        $reason = (string) $input['reason_code'];
        $this->reasons->get($reason);
        // The request already enforced canonical distinct ids and exact coverage of versions.
        $ids = array_map('intval', $input['guest_ids']);
        sort($ids);
        $versions = $input['moderation_versions'];
        $versionIds = array_map('intval', array_keys($versions));
        if (count($versions) !== count($ids) || array_diff($ids, $versionIds) !== []) {
            throw ValidationException::withMessages(['moderation_versions' => 'Every selected guest requires its rendered moderation version.']);
        }
        $expectedCycle = (string) $input['expected_cycle'];

        return DB::transaction(function () use ($actor, $parent, $ids, $versions, $reason, $expectedCycle): array {
            $wedding = $this->lock->handle($actor, $parent);
            app(RequireCurrentWeddingCycle::class)->handle($wedding, $expectedCycle);

            $guests = Guest::query()->where('wedding_id', $wedding->id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($guests->count() !== count($ids)) {
                throw ValidationException::withMessages(['guest_ids' => 'One or more selected guests are unavailable.']);
            }
            $challenges = PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->orderBy('id')->lockForUpdate()->get();
            $now = now('UTC');
            $toApply = [];
            $alreadyRemoved = 0;
            foreach ($ids as $id) {
                $guest = $guests->get($id);
                $expected = $versions[(string) $id];
                if ($guest->removed_at !== null) {
                    if ($guest->removal_reason_code === $reason && $guest->moderation_version === $expected + 1) {
                        // Exact retry of a completed removal: stay silent and create no second intent.
                        $alreadyRemoved++;

                        continue;
                    }

                    throw ValidationException::withMessages(['guest_ids' => 'One or more selected guests changed. Reload and review the selection.']);
                }
                if ($guest->moderation_version !== $expected) {
                    throw ValidationException::withMessages(['guest_ids' => 'One or more selected guests changed. Reload and review the selection.']);
                }
                $toApply[] = $guest;
            }
            $intents = [];
            foreach ($toApply as $guest) {
                $this->moderation->prepareRemove($guest, $reason, $now, $challenges);
                if (! $guest->save()) {
                    throw new \RuntimeException('Moderation could not be saved.');
                }
                $intents[] = $this->moderation->insertRemovalIntent($guest, $reason, $now);
            }
            foreach ($intents as $intent) {
                $this->moderation->dispatchAfterCommit($intent);
            }

            return ['removed' => count($toApply), 'already_removed' => $alreadyRemoved];
        }, 3);
    }
}
