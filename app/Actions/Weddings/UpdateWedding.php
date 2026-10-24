<?php

namespace App\Actions\Weddings;

use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UpdateWedding
{
    public function __construct(
        private DetermineWeddingLifecycleStatus $determineWeddingLifecycleStatus
    ) {}

    /**
     * Update an active wedding and synchronize its lifecycle status immediately.
     *
     * @param  array{wedding_name: string, bride_name: string, groom_name: string, wedding_date: string, wedding_end_date: string, description?: string|null, initial_guest_count?: int|null, venue: string, address: string, city: string}  $validatedData
     */
    public function handle(Wedding $wedding, array $validatedData): Wedding
    {
        return DB::transaction(function () use ($wedding, $validatedData): Wedding {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            if ($wedding->onboarding_status !== 'completed') {
                throw ValidationException::withMessages([
                    'wedding' => __('Wedding onboarding must be completed before normal updates.'),
                ]);
            }

            $status = $this->determineWeddingLifecycleStatus->handle(
                $validatedData['wedding_date'],
                $validatedData['wedding_end_date']
            );

            if (! $wedding->update([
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
            ])) {
                throw new RuntimeException('Wedding update was refused.');
            }

            return $wedding;
        }, 3);
    }
}
