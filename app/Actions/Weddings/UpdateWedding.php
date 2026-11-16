<?php

namespace App\Actions\Weddings;

use App\Actions\Guests\AuthorizeGuestOwner;
use App\Actions\Guests\PreserveGuestInvitationExpiry;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UpdateWedding
{
    public function __construct(
        private DetermineWeddingLifecycleStatus $determineWeddingLifecycleStatus,
        private AuthorizeGuestOwner $authorize,
        private PreserveGuestInvitationExpiry $expiry,
    ) {}

    /**
     * Update an active wedding and synchronize its lifecycle status immediately.
     *
     * @param  array<string, mixed>  $validatedData
     */
    public function handle(User $actor, Wedding $parent, array $validatedData): Wedding
    {
        if (array_key_exists('initial_guest_count', $validatedData)) {
            throw ValidationException::withMessages([
                'initial_guest_count' => __('The initial guest estimate is initialized during onboarding.'),
            ]);
        }
        $expectedCycle = $validatedData['expected_cycle'] ?? '';

        return DB::transaction(function () use ($actor, $parent, $validatedData, $expectedCycle): Wedding {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            $this->authorize->handle($actor, $wedding);
            if ($wedding->onboarding_status !== 'completed') {
                throw ValidationException::withMessages([
                    'wedding' => __('Wedding onboarding must be completed before normal updates.'),
                ]);
            }
            app(RequireCurrentWeddingCycle::class)->handle($wedding, is_string($expectedCycle) ? $expectedCycle : '');

            $status = $this->determineWeddingLifecycleStatus->handle(
                $validatedData['wedding_date'],
                $validatedData['wedding_end_date']
            );

            $this->expiry->handle($wedding, now('UTC'));

            $wedding->fill([
                'wedding_name' => $validatedData['wedding_name'],
                'bride_name' => $validatedData['bride_name'],
                'groom_name' => $validatedData['groom_name'],
                'wedding_date' => $validatedData['wedding_date'],
                'wedding_end_date' => $validatedData['wedding_end_date'],
                'description' => $validatedData['description'] ?? null,
                'venue' => $validatedData['venue'],
                'address' => $validatedData['address'],
                'city' => $validatedData['city'],
                'status' => $status,
            ]);

            $this->expiry->handle($wedding, now('UTC'));
            if (! $wedding->save()) {
                throw new RuntimeException('Wedding could not be saved.');
            }

            return $wedding;
        }, 3);
    }
}
