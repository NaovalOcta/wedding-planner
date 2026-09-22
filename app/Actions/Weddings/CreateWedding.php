<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;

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
            $wedding = Wedding::query()->create([
                'wedding_name' => $validatedData['wedding_name'],
                'bride_name' => $validatedData['bride_name'],
                'groom_name' => $validatedData['groom_name'],
                'wedding_date' => $validatedData['wedding_date'],
                'wedding_end_date' => $validatedData['wedding_end_date'],
                'description' => $validatedData['description'] ?? null,
                'status' => 'Planning',
                'rsvp_deadline_days_before' => 15,
                'onboarding_status' => null,
                'initial_guest_count' => $validatedData['initial_guest_count'] ?? null,
                'venue' => $validatedData['venue'],
                'address' => $validatedData['address'],
                'city' => $validatedData['city'],
            ]);

            WeddingMember::query()->create([
                'user_id' => $user->id,
                'wedding_id' => $wedding->id,
                'role' => 'owner',
            ]);

            return $wedding;
        });
    }
}
