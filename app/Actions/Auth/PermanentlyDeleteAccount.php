<?php

namespace App\Actions\Auth;

use App\Jobs\CleanUpDeletedAccountProfilePhoto;
use App\Models\User;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PermanentlyDeleteAccount
{
    /**
     * Delete an eligible account and its owned Wedding aggregates atomically.
     */
    public function handle(User $user): bool
    {
        return DB::transaction(function () use ($user): bool {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($account->password !== $user->password) {
                throw ValidationException::withMessages([
                    'account' => __('Account credentials changed. Please log in again before confirming permanent deletion.'),
                ]);
            }

            if (! $account->isEligibleForPermanentDeletion()) {
                throw ValidationException::withMessages([
                    'account' => __('This account is not eligible for permanent deletion.'),
                ]);
            }

            return $this->deleteAccount($account);
        });
    }

    /**
     * Apply the approved retention policy to a captured internal candidate.
     */
    public function handleAutomatically(int $accountId, string $deactivatedAt): bool
    {
        $parsed = date_parse_from_format('Y-m-d H:i:s', $deactivatedAt);

        if ($parsed['error_count'] > 0 || $parsed['warning_count'] > 0 || $parsed['year'] < 1) {
            return false;
        }

        return DB::transaction(function () use ($accountId, $deactivatedAt): bool {
            $account = User::query()->lockForUpdate()->find($accountId);

            if ($account === null
                || $account->getRawOriginal('deactivated_at') !== $deactivatedAt
                || ! $account->isEligibleForPermanentDeletion()) {
                return false;
            }

            $this->deleteAccount($account);

            return true;
        });
    }

    /**
     * Delete the locked account using the shared transactional invariants.
     */
    private function deleteAccount(User $account): bool
    {
        $photoCleanupQueued = false;

        if ($account->profile_photo !== null) {
            try {
                if (User::query()->whereKeyNot($account->id)->where('profile_photo', $account->profile_photo)->exists()) {
                    throw new RuntimeException('Profile photo cleanup target is shared.');
                }

                $fingerprint = CleanUpDeletedAccountProfilePhoto::fingerprint($account->profile_photo);
            } catch (Throwable) {
                report(new RuntimeException('Account deletion profile photo inspection failed [unsafe_or_uninspectable_target].'));

                throw ValidationException::withMessages([
                    'account' => "Penghapusan akun belum berhasil\n\nKami belum dapat menyelesaikan penghapusan akun Anda karena terdapat kendala saat memeriksa file foto profil.\n\nAkun dan data Anda belum dihapus. Silakan coba kembali nanti atau hubungi tim dukungan melalui email resmi aplikasi.",
                ]);
            }

            try {
                $job = new CleanUpDeletedAccountProfilePhoto($account->profile_photo, $fingerprint);
                $queue = Queue::connection('database');

                if (! $queue instanceof DatabaseQueue || $queue->getDatabase() !== $account->getConnection()) {
                    throw new RuntimeException('Transactional profile photo cleanup is unavailable.');
                }

                $jobId = Bus::dispatchToQueue($job->onConnection('database')->onQueue('account-profile-photo-cleanup'));

                if ($jobId === null || $jobId === false || $jobId === '') {
                    throw new RuntimeException('Profile photo cleanup could not be recorded.');
                }

                $photoCleanupQueued = true;
            } catch (Throwable) {
                report(new RuntimeException('Required account profile photo cleanup could not be recorded safely.'));

                throw ValidationException::withMessages([
                    'account' => __('Account deletion could not be completed safely. Your account remains intact. Please try again or contact support.'),
                ]);
            }
        }

        $candidateOwnedWeddingIds = DB::table('wedding_members')->where('user_id', $account->id)->where('role', 'owner')->orderBy('wedding_id')->pluck('wedding_id')->all();
        DB::table('weddings')->whereIn('id', $candidateOwnedWeddingIds)->orderBy('id')->lockForUpdate()->get(['id']);
        $memberships = DB::table('wedding_members')->where('user_id', $account->id)->orderBy('wedding_id')->lockForUpdate()->get(['wedding_id', 'role']);
        $ownedWeddingIds = $memberships->where('role', 'owner')->pluck('wedding_id')->all();
        $foreignWeddingIds = $memberships->where('role', '!=', 'owner')->pluck('wedding_id')->all();
        if ($candidateOwnedWeddingIds !== $ownedWeddingIds) {
            throw ValidationException::withMessages(['account' => __('Wedding ownership changed during account deletion. No changes were saved. Please retry.')]);
        }

        $eventIds = collect();
        $guestIds = collect();
        $challengeIds = collect();
        $deliveryIds = collect();
        $rsvpIds = collect();

        if ($ownedWeddingIds !== []) {
            $eventIds = DB::table('events')->whereIn('wedding_id', $ownedWeddingIds)->orderBy('id')->lockForUpdate()->pluck('id');
            $challengeIds = DB::table('phone_verification_challenges')->whereIn('wedding_id', $ownedWeddingIds)->orderBy('id')->lockForUpdate()->pluck('id');
            $guestIds = DB::table('guests')->whereIn('wedding_id', $ownedWeddingIds)->orderBy('id')->lockForUpdate()->pluck('id');
            $grantEdges = DB::table('phone_verification_challenges as c')
                ->join('guests as g', 'g.id', '=', 'c.reconfirmation_guest_id')
                ->where(fn ($query) => $query->whereIn('c.wedding_id', $ownedWeddingIds)->orWhereIn('g.id', $guestIds))
                ->orderBy('c.id')->lockForUpdate()->get(['c.wedding_id as challenge_wedding_id', 'g.wedding_id as guest_wedding_id']);
            if ($grantEdges->contains(fn (object $edge): bool => $edge->challenge_wedding_id !== $edge->guest_wedding_id)) {
                throw ValidationException::withMessages(['account' => __('Reconfirmation ownership integrity could not be verified.')]);
            }
            $eventGuestEdges = DB::table('event_guest as eg')
                ->leftJoin('events as e', 'e.id', '=', 'eg.event_id')
                ->leftJoin('guests as g', 'g.id', '=', 'eg.guest_id')
                ->where(fn ($query) => $query->whereIn('eg.event_id', $eventIds)->orWhereIn('eg.guest_id', $guestIds))
                ->orderBy('eg.event_id')->orderBy('eg.guest_id')->lockForUpdate()
                ->get(['e.wedding_id as event_wedding_id', 'g.wedding_id as guest_wedding_id']);

            if ($eventGuestEdges->contains(fn (object $edge): bool => $edge->event_wedding_id === null
                || $edge->guest_wedding_id === null || $edge->event_wedding_id !== $edge->guest_wedding_id)) {
                throw ValidationException::withMessages(['account' => __('Event–Guest ownership integrity could not be verified.')]);
            }
            $foreignEventTasks = DB::table('tasks')->join('events', 'events.id', '=', 'tasks.event_id')
                ->where(fn ($query) => $query->whereIn('tasks.wedding_id', $ownedWeddingIds)->orWhereIn('tasks.event_id', $eventIds))
                ->whereColumn('tasks.wedding_id', '!=', 'events.wedding_id')
                ->orderBy('tasks.id')->lockForUpdate()->get(['tasks.id']);

            if ($foreignEventTasks->isNotEmpty()) {
                throw ValidationException::withMessages(['account' => __('Event dependency ownership integrity could not be verified.')]);
            }

            $rsvpIds = DB::table('rsvps')->whereIn('guest_id', $guestIds)->orderBy('id')->lockForUpdate()->pluck('id');
            $deliveryIds = DB::table('guest_message_deliveries')->whereIn('guest_id', $guestIds)->orderBy('id')->lockForUpdate()->pluck('id');

            $vendorIds = DB::table('wedding_vendors')->whereIn('wedding_id', $ownedWeddingIds)
                ->orderBy('id')->lockForUpdate()->pluck('id');
            $budgetIds = DB::table('budgets')->whereIn('wedding_id', $ownedWeddingIds)->orderBy('id')->pluck('id');
            DB::table('budget_categories')
                ->whereIn('id', DB::table('budgets')->whereIn('id', $budgetIds)->select('budget_category_id'))
                ->orWhereIn('id', DB::table('wedding_vendors')->whereIn('id', $vendorIds)->select('budget_category_id'))
                ->orderBy('id')->lockForUpdate()->get(['id']);
            DB::table('budgets')->whereIn('id', $budgetIds)->orderBy('id')->lockForUpdate()->get(['id']);
            $expenseIds = DB::table('expenses')
                ->where(fn ($query) => $query->whereIn('budget_id', $budgetIds)
                    ->orWhereIn('wedding_vendor_id', $vendorIds)->orWhereIn('canonical_vendor_id', $vendorIds))
                ->orderBy('id')->lockForUpdate()->pluck('id');
            $appointmentIds = DB::table('appointments')
                ->where(fn ($query) => $query->whereIn('wedding_id', $ownedWeddingIds)->orWhereIn('wedding_vendor_id', $vendorIds))
                ->orderBy('id')->lockForUpdate()->pluck('id');

            $ownedGroups = DB::table('recurrence_groups')->whereIn('wedding_id', $ownedWeddingIds)->orderBy('id')->lockForUpdate()->get(['id', 'wedding_id', 'recurrence_count']);
            $resolutionIds = DB::table('vendor_obligation_resolutions')->whereIn('wedding_id_snapshot', $ownedWeddingIds)
                ->orderBy('id')->lockForUpdate()->pluck('id');
            $corruptGroups = DB::table('appointments as a')->leftJoin('recurrence_groups as g', 'g.id', '=', 'a.recurrence_group_id')
                ->where(fn ($q) => $q->whereIn('a.wedding_id', $ownedWeddingIds)->orWhereIn('g.wedding_id', $ownedWeddingIds))
                ->where(function ($q): void {
                    $q->where(fn ($pair) => $pair->whereNull('a.recurrence_group_id')->whereNotNull('a.recurrence_sequence'))
                        ->orWhere(fn ($pair) => $pair->whereNotNull('a.recurrence_group_id')->where(function ($invalid): void {
                            $invalid->whereNull('g.id')->orWhereColumn('a.wedding_id', '!=', 'g.wedding_id')->orWhereNull('a.recurrence_sequence')->orWhere('a.recurrence_sequence', '<', 1)->orWhereColumn('a.recurrence_sequence', '>', 'g.recurrence_count');
                        }));
                })->lockForUpdate()->get(['a.id']);
            if ($corruptGroups->isNotEmpty()) {
                throw ValidationException::withMessages(['account' => __('Recurrence ownership integrity could not be verified.')]);
            }

            $foreignVendorCategory = DB::table('wedding_vendors')
                ->join('budget_categories', 'budget_categories.id', '=', 'wedding_vendors.budget_category_id')
                ->where(fn ($query) => $query->whereIn('budget_categories.wedding_id', $ownedWeddingIds)->orWhereIn('wedding_vendors.wedding_id', $ownedWeddingIds))
                ->whereNotNull('budget_categories.wedding_id')
                ->whereColumn('wedding_vendors.wedding_id', '!=', 'budget_categories.wedding_id')
                ->lockForUpdate()->get(['wedding_vendors.id']);
            $foreignVendorAppointment = DB::table('appointments')
                ->join('wedding_vendors', 'wedding_vendors.id', '=', 'appointments.wedding_vendor_id')
                ->where(fn ($query) => $query->whereIn('wedding_vendors.wedding_id', $ownedWeddingIds)->orWhereIn('appointments.wedding_id', $ownedWeddingIds))
                ->whereColumn('appointments.wedding_id', '!=', 'wedding_vendors.wedding_id')
                ->lockForUpdate()->get(['appointments.id']);
            $foreignVendorExpense = DB::table('expenses')
                ->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
                ->join('wedding_vendors', 'wedding_vendors.id', '=', 'expenses.wedding_vendor_id')
                ->where(fn ($query) => $query->whereIn('wedding_vendors.wedding_id', $ownedWeddingIds)->orWhereIn('budgets.wedding_id', $ownedWeddingIds))
                ->whereColumn('budgets.wedding_id', '!=', 'wedding_vendors.wedding_id')
                ->lockForUpdate()->get(['expenses.id']);
            $foreignCanonicalVendorExpense = DB::table('expenses')
                ->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
                ->join('wedding_vendors', 'wedding_vendors.id', '=', 'expenses.canonical_vendor_id')
                ->where(fn ($query) => $query->whereIn('wedding_vendors.wedding_id', $ownedWeddingIds)->orWhereIn('budgets.wedding_id', $ownedWeddingIds))
                ->whereColumn('budgets.wedding_id', '!=', 'wedding_vendors.wedding_id')
                ->lockForUpdate()->get(['expenses.id']);
            $foreignVendorBudget = DB::table('wedding_vendors')
                ->join('budgets', 'budgets.id', '=', 'wedding_vendors.budget_id')
                ->where(fn ($query) => $query->whereIn('wedding_vendors.wedding_id', $ownedWeddingIds)->orWhereIn('budgets.wedding_id', $ownedWeddingIds))
                ->whereColumn('budgets.wedding_id', '!=', 'wedding_vendors.wedding_id')
                ->lockForUpdate()->get(['wedding_vendors.id']);

            if ($foreignVendorCategory->isNotEmpty() || $foreignVendorAppointment->isNotEmpty() || $foreignVendorExpense->isNotEmpty()
                || $foreignCanonicalVendorExpense->isNotEmpty() || $foreignVendorBudget->isNotEmpty()) {
                throw ValidationException::withMessages(['account' => __('Vendor dependency ownership integrity could not be verified.')]);
            }

            $hasForeignChecklistReference = DB::table('tasks')
                ->join('checklists', 'checklists.id', '=', 'tasks.checklist_id')
                ->whereIn('checklists.wedding_id', $ownedWeddingIds)
                ->whereColumn('tasks.wedding_id', '!=', 'checklists.wedding_id')
                ->exists();

            if ($hasForeignChecklistReference) {
                throw ValidationException::withMessages([
                    'account' => __('Checklist ownership integrity could not be verified.'),
                ]);
            }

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
            ->whereIn('wedding_id', $ownedWeddingIds)
            ->orWhere('invited_user_id', $account->id)
            ->orWhere('invited_by_user_id', $account->id)
            ->delete();

        DB::table('notifications')
            ->where('user_id', $account->id)
            ->orWhereIn('wedding_id', $ownedWeddingIds)
            ->delete();

        if ($ownedWeddingIds !== []) {
            if ($resolutionIds->isNotEmpty()
                && DB::table('vendor_obligation_resolutions')->whereIn('id', $resolutionIds)->delete() !== $resolutionIds->count()) {
                throw new RuntimeException('Owned Vendor obligation evidence could not be deleted.');
            }

            if (DB::table('phone_verification_challenges')->whereIn('id', $challengeIds)->delete() !== $challengeIds->count()
                || DB::table('guest_message_deliveries')->whereIn('id', $deliveryIds)->delete() !== $deliveryIds->count()) {
                throw new RuntimeException('Owned Guest verification or delivery dependencies could not be deleted.');
            }

            DB::table('event_guest')->whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds)->delete();
            DB::table('rundown_items')->whereIn('event_id', $eventIds)->delete();
            DB::table('tasks')->whereIn('wedding_id', $ownedWeddingIds)->delete();
            if ($expenseIds->isNotEmpty() && DB::table('expenses')->whereIn('id', $expenseIds)->delete() !== $expenseIds->count()) {
                throw new RuntimeException('Owned Expenses could not be deleted.');
            }
            if (DB::table('rsvps')->whereIn('id', $rsvpIds)->delete() !== $rsvpIds->count()) {
                throw new RuntimeException('Owned Guest responses could not be deleted.');
            }
            if ($appointmentIds->isNotEmpty()
                && DB::table('appointments')->whereIn('id', $appointmentIds)->delete() !== $appointmentIds->count()) {
                throw new RuntimeException('Owned Appointments could not be deleted.');
            }
            if (DB::table('recurrence_groups')->whereIn('wedding_id', $ownedWeddingIds)->delete() !== $ownedGroups->count()) {
                throw new RuntimeException('Owned recurrence groups could not be deleted.');
            }
            DB::table('wedding_members')->whereIn('wedding_id', $ownedWeddingIds)->delete();
            DB::table('checklists')->whereIn('wedding_id', $ownedWeddingIds)->delete();
            DB::table('events')->whereIn('wedding_id', $ownedWeddingIds)->delete();
            if ($vendorIds->isNotEmpty() && DB::table('wedding_vendors')->whereIn('id', $vendorIds)->delete() !== $vendorIds->count()) {
                throw new RuntimeException('Owned Wedding Vendors could not be deleted.');
            }
            if ($budgetIds->isNotEmpty() && DB::table('budgets')->whereIn('id', $budgetIds)->delete() !== $budgetIds->count()) {
                throw new RuntimeException('Owned Budgets could not be deleted.');
            }
            DB::table('budget_categories')->whereIn('wedding_id', $ownedWeddingIds)->delete();
            if (DB::table('guests')->whereIn('id', $guestIds)->delete() !== $guestIds->count()) {
                throw new RuntimeException('Owned Guests could not be deleted.');
            }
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

        if (! $account->delete()) {
            throw new RuntimeException('Account could not be permanently deleted.');
        }

        return $photoCleanupQueued;
    }
}
