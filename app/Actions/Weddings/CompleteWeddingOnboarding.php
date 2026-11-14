<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompleteWeddingOnboarding
{
    public function __construct(private DetermineWeddingLifecycleStatus $determineWeddingLifecycleStatus) {}

    /**
     * Same-root re-onboarding. The cycle epoch is revalidated under the
     * locked root; a stale completion mutates nothing. Only the approved
     * Information allowlist, the computed lifecycle and fresh cycle
     * capacity are initialized — estimation fields never come from the
     * record being re-onboarded.
     *
     * @param  array{wedding_name: string, bride_name: string, groom_name: string, wedding_date: string, wedding_end_date: string, description: string|null, initial_guest_count: int|null, venue: string, address: string, city: string, expected_cycle: string}  $validatedData
     */
    public function handle(User $user, Wedding $wedding, array $validatedData): Wedding
    {
        return DB::transaction(function () use ($user, $wedding, $validatedData): Wedding {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! $lockedUser->isEligibleForWeddingInvitation()) {
                abort(403);
            }

            $lockedWedding = Wedding::query()->whereKey($wedding->id)->lockForUpdate()->firstOrFail();
            $membership = WeddingMember::query()
                ->where('user_id', $lockedUser->id)
                ->where('wedding_id', $lockedWedding->id)
                ->where('role', 'owner')
                ->lockForUpdate()
                ->first();
            abort_unless($membership !== null, 403);

            app(RequireCurrentWeddingCycle::class)->handle($lockedWedding, $validatedData['expected_cycle']);

            if ($lockedWedding->onboarding_status !== 'incomplete') {
                throw ValidationException::withMessages([
                    'wedding' => __('This Wedding does not require onboarding.'),
                ]);
            }

            $estimate = $validatedData['initial_guest_count'] ?? null;
            $lockedWedding->update([
                'wedding_name' => $validatedData['wedding_name'],
                'bride_name' => $validatedData['bride_name'],
                'groom_name' => $validatedData['groom_name'],
                'wedding_date' => $validatedData['wedding_date'],
                'wedding_end_date' => $validatedData['wedding_end_date'],
                'description' => $validatedData['description'] ?? null,
                'initial_guest_count' => $estimate,
                'venue' => $validatedData['venue'],
                'address' => $validatedData['address'],
                'city' => $validatedData['city'],
                'status' => $this->determineWeddingLifecycleStatus->handle(
                    $validatedData['wedding_date'],
                    $validatedData['wedding_end_date'],
                ),
                'onboarding_status' => 'completed',
            ]);
            $lockedWedding->forceFill(InitializeWeddingCycle::forEstimate($estimate))->save();

            return $lockedWedding;
        }, 3);
    }
}
