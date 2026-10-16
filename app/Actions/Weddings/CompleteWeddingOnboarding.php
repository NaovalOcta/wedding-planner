<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompleteWeddingOnboarding
{
    public function __construct(private DetermineWeddingLifecycleStatus $determineWeddingLifecycleStatus) {}

    /**
     * @param  array{wedding_name: string, bride_name: string, groom_name: string, wedding_date: string, wedding_end_date: string, description: string|null, initial_guest_count: int|null, venue: string, address: string, city: string}  $validatedData
     */
    public function handle(User $user, Wedding $wedding, array $validatedData): Wedding
    {
        return DB::transaction(function () use ($user, $wedding, $validatedData): Wedding {
            $lockedWedding = Wedding::query()->whereKey($wedding->id)->lockForUpdate()->firstOrFail();

            if (! $user->weddingMemberships()->where('wedding_id', $lockedWedding->id)->where('role', 'owner')->exists()) {
                abort(403);
            }

            if ($lockedWedding->onboarding_status !== 'incomplete') {
                throw ValidationException::withMessages([
                    'wedding' => __('This Wedding does not require onboarding.'),
                ]);
            }

            $lockedWedding->update([
                ...$validatedData,
                'status' => $this->determineWeddingLifecycleStatus->handle(
                    $validatedData['wedding_date'],
                    $validatedData['wedding_end_date'],
                ),
                'onboarding_status' => 'completed',
            ]);

            return $lockedWedding;
        });
    }
}
