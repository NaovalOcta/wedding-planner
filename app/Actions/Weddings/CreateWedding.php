<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateWedding
{
    /**
     * Create a wedding and its creator-owner membership atomically.
     *
     * @param  array{wedding_name: string, bride_name: string, groom_name: string, wedding_date: string, wedding_end_date: string, description?: string|null, initial_guest_count?: int|null, venue: string, address: string, city: string}  $validatedData
     */
    public function handle(User $user, array $validatedData): Wedding
    {
        return DB::transaction(function () use ($user, $validatedData): Wedding {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($user->weddingMemberships()->where('role', 'owner')->exists()) {
                throw ValidationException::withMessages([
                    'wedding' => __('This account already owns a Wedding.'),
                ]);
            }

            $estimate = $validatedData['initial_guest_count'] ?? null;
            $wedding = Wedding::query()->create([
                'wedding_name' => $validatedData['wedding_name'],
                'bride_name' => $validatedData['bride_name'],
                'groom_name' => $validatedData['groom_name'],
                'wedding_date' => $validatedData['wedding_date'],
                'wedding_end_date' => $validatedData['wedding_end_date'],
                'description' => $validatedData['description'] ?? null,
                'status' => 'Planning',
                'onboarding_status' => 'completed',
                'initial_guest_count' => $estimate,
                'venue' => $validatedData['venue'],
                'address' => $validatedData['address'],
                'city' => $validatedData['city'],
            ]);
            $wedding->forceFill(InitializeWeddingCycle::forEstimate($estimate))->save();

            WeddingMember::query()->create([
                'user_id' => $user->id,
                'wedding_id' => $wedding->id,
                'role' => 'owner',
            ]);

            return $wedding;
        });
    }
}
