<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;

/**
 * Internal Wedding Reset orchestration. Authorizes the actor under the
 * established User -> Wedding lock order, compares the exact expected
 * planning cycle, erases the previous cycle graph, revokes the public
 * invitation authority and transitions the root to an incomplete,
 * re-onboarding-required state in one transaction.
 *
 * A committed Reset can never be repeated by the same request: a replay
 * (current cycle exactly one ahead of the expected cycle, onboarding
 * incomplete) changes nothing and is reported so the caller can redirect
 * informationally. Every failure rolls the whole operation back; the
 * caller never observes a partially reset Wedding.
 *
 * The operational HTTP entry point for this action remains unregistered
 * until the Wedding Reset release gate is approved.
 */
class ResetWedding
{
    public function __construct(
        private AuthorizeWeddingReset $authorize,
        private ClassifyWeddingReset $classify,
        private DeleteWeddingCycleData $cleanup,
    ) {}

    /**
     * @return array{outcome: 'reset'|'replay'}
     */
    public function handle(User $actor, Wedding $wedding, string $expectedCycle): array
    {
        return DB::transaction(function () use ($actor, $wedding, $expectedCycle): array {
            $lockedWedding = $this->authorize->handle($actor, $wedding);
            $classification = $this->classify->handle($lockedWedding, $expectedCycle);

            if ($classification === 'replay') {
                return ['outcome' => 'replay'];
            }

            $this->cleanup->handle($lockedWedding);
            $this->transitionToIncomplete($lockedWedding, $expectedCycle);

            return ['outcome' => 'reset'];
        }, 3);
    }

    /**
     * Clear the public invitation authority without decrypting the previous
     * ciphertext, restore the baseline RSVP cycle settings and advance the
     * planning cycle exactly once. The checked UPDATE re-asserts the expected
     * epoch so a lost or racing first writer always wins and the loser rolls
     * back instead of double-applying the transition.
     */
    private function transitionToIncomplete(Wedding $lockedWedding, string $expectedCycle): void
    {
        $updated = DB::table('weddings')
            ->where('id', $lockedWedding->id)
            ->where('planning_cycle_version', $expectedCycle)
            ->where('onboarding_status', 'completed')
            ->where('planning_cycle_version', '<', '18446744073709551615')
            ->update([
                'onboarding_status' => 'incomplete',
                'guest_invitation_token_hash' => null,
                'guest_invitation_token_encrypted' => null,
                'guest_invitation_generation' => DB::raw('guest_invitation_generation + 1'),
                'guest_invitation_expires_at' => null,
                'guest_invitation_invalidated_at' => now('UTC'),
                ...InitializeWeddingCycle::forEstimate(null),
                'planning_cycle_version' => DB::raw('planning_cycle_version + 1'),
                'updated_at' => now('UTC'),
            ]);

        if ($updated !== 1) {
            throw new StaleWeddingCycle('The planning cycle has changed.');
        }
    }
}
