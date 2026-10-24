<?php

namespace App\Actions\Weddings;

use App\Actions\Guests\AuthorizeGuestOwner;
use App\Actions\Guests\PreserveGuestInvitationExpiry;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
     * @param  array{wedding_name: string, bride_name: string, groom_name: string, wedding_date: string, wedding_end_date: string, description?: string|null, initial_guest_count?: int|null, venue: string, address: string, city: string}  $validatedData
     */
    public function handle(User $actor, Wedding $parent, array $validatedData): Wedding
    {
        return DB::transaction(function () use ($actor, $parent, $validatedData): Wedding {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            $this->authorize->handle($actor, $wedding);
            if ($wedding->onboarding_status !== 'completed') {
                throw ValidationException::withMessages([
                    'wedding' => __('Wedding onboarding must be completed before normal updates.'),
                ]);
            }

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
                'initial_guest_count' => $validatedData['initial_guest_count'] ?? null,
                'venue' => $validatedData['venue'],
                'address' => $validatedData['address'],
                'city' => $validatedData['city'],
                'status' => $status,
            ]);

            $this->expiry->handle($wedding, now('UTC'));
            if (! $wedding->save()) {
                throw new \RuntimeException('Wedding could not be saved.');
            }

            return $wedding;
        }, 3);
    }
}
