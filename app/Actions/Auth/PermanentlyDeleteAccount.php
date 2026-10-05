<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PermanentlyDeleteAccount
{
    /**
     * Delete an eligible account and its owned Wedding aggregates atomically.
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $account->isEligibleForPermanentDeletion()) {
                throw ValidationException::withMessages([
                    'account' => __('This account is not eligible for permanent deletion.'),
                ]);
            }

            $memberships = DB::table('wedding_members')
                ->where('user_id', $account->id)
                ->lockForUpdate()
                ->get(['wedding_id', 'role']);

            $ownedWeddingIds = $memberships
                ->where('role', 'owner')
                ->pluck('wedding_id')
                ->all();
            $foreignWeddingIds = $memberships
                ->where('role', '!=', 'owner')
                ->pluck('wedding_id')
                ->all();

            if ($ownedWeddingIds !== []) {
                $hasForeignCategoryReference = DB::table('budgets')
                    ->join('budget_categories', 'budget_categories.id', '=', 'budgets.budget_category_id')
                    ->whereIn('budget_categories.wedding_id', $ownedWeddingIds)
                    ->whereColumn('budgets.wedding_id', '!=', 'budget_categories.wedding_id')
                    ->exists();

                if ($hasForeignCategoryReference) {
                    throw ValidationException::withMessages([
                        'account' => __('Budget category ownership integrity could not be verified.'),
                    ]);
                }

                $ownerCounts = DB::table('wedding_members')
                    ->selectRaw('wedding_id, count(*) as owner_count')
                    ->whereIn('wedding_id', $ownedWeddingIds)
                    ->where('role', 'owner')
                    ->groupBy('wedding_id')
                    ->lockForUpdate()
                    ->pluck('owner_count', 'wedding_id');

                foreach ($ownedWeddingIds as $weddingId) {
                    if ((int) ($ownerCounts[$weddingId] ?? 0) !== 1) {
                        throw ValidationException::withMessages([
                            'account' => __('Wedding ownership integrity could not be verified.'),
                        ]);
                    }
                }
            }

            DB::table('wedding_invitations')
                ->where(function ($query) use ($account, $ownedWeddingIds): void {
                    $query->where('invited_user_id', $account->id)
                        ->orWhere('invited_by_user_id', $account->id)
                        ->orWhereIn('wedding_id', $ownedWeddingIds);
                })
                ->delete();

            DB::table('notifications')
                ->where('user_id', $account->id)
                ->orWhereIn('wedding_id', $ownedWeddingIds)
                ->delete();

            if ($ownedWeddingIds !== []) {
                $eventIds = DB::table('events')->whereIn('wedding_id', $ownedWeddingIds)->pluck('id');
                $guestIds = DB::table('guests')->whereIn('wedding_id', $ownedWeddingIds)->pluck('id');
                $budgetIds = DB::table('budgets')->whereIn('wedding_id', $ownedWeddingIds)->pluck('id');

                DB::table('event_guest')->whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds)->delete();
                DB::table('rundown_items')->whereIn('event_id', $eventIds)->delete();
                DB::table('tasks')->whereIn('wedding_id', $ownedWeddingIds)->delete();
                DB::table('expenses')->whereIn('budget_id', $budgetIds)->delete();
                DB::table('rsvps')->whereIn('guest_id', $guestIds)->delete();
                DB::table('appointments')->whereIn('wedding_id', $ownedWeddingIds)->delete();
                DB::table('wedding_members')->whereIn('wedding_id', $ownedWeddingIds)->delete();
                DB::table('checklists')->whereIn('wedding_id', $ownedWeddingIds)->delete();
                DB::table('events')->whereIn('wedding_id', $ownedWeddingIds)->delete();
                DB::table('budgets')->whereIn('wedding_id', $ownedWeddingIds)->delete();
                DB::table('budget_categories')->whereIn('wedding_id', $ownedWeddingIds)->delete();
                DB::table('guests')->whereIn('wedding_id', $ownedWeddingIds)->delete();
                DB::table('wedding_vendors')->whereIn('wedding_id', $ownedWeddingIds)->delete();
                DB::table('weddings')->whereIn('id', $ownedWeddingIds)->delete();
            }

            DB::table('wedding_members')
                ->where('user_id', $account->id)
                ->whereIn('wedding_id', $foreignWeddingIds)
                ->delete();

            DB::table('user_authentication_identities')->where('user_id', $account->id)->delete();
            DB::table('password_reset_tokens')->where('email', $account->email)->delete();
            DB::table('sessions')->where('user_id', $account->id)->delete();
            DB::table('notifications')->where('user_id', $account->id)->delete();

            $account->delete();
        });
    }
}
