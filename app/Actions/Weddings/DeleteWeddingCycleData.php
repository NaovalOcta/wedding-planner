<?php

namespace App\Actions\Weddings;

use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Checklist;
use App\Models\Expense;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\RecurrenceGroup;
use App\Models\Rsvp;
use App\Models\Task;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * Internal Wedding cycle graph cleanup. The caller holds a locked Wedding
 * inside its own transaction and owns authorization, lifecycle and cycle
 * classification; this action only erases in-scope cycle data safely.
 *
 * Any cross-Wedding edge (in either direction) aborts generically before a
 * single row is removed, and nothing is committed unless every child group
 * and the final verification succeed.
 */
class DeleteWeddingCycleData
{
    public function handle(Wedding $lockedWedding): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Wedding cycle cleanup requires a transaction.');
        }
        $weddingId = $lockedWedding->id;

        $eventIds = DB::table('events')->where('wedding_id', $weddingId)->orderBy('id')->lockForUpdate()->pluck('id');
        $guestIds = Guest::query()->where('wedding_id', $weddingId)->orderBy('id')->lockForUpdate()->pluck('id');
        $challengeIds = PhoneVerificationChallenge::query()->where('wedding_id', $weddingId)->orderBy('id')->lockForUpdate()->pluck('id');
        $deliveryIds = GuestMessageDelivery::query()->whereIn('guest_id', $guestIds)->orderBy('id')->lockForUpdate()->pluck('id');
        $rsvpIds = Rsvp::query()->whereIn('guest_id', $guestIds)->orderBy('id')->lockForUpdate()->pluck('id');
        $checklistIds = Checklist::query()->where('wedding_id', $weddingId)->orderBy('id')->lockForUpdate()->pluck('id');
        $vendorIds = WeddingVendor::query()->where('wedding_id', $weddingId)->orderBy('id')->lockForUpdate()->pluck('id');
        $budgetIds = Budget::query()->where('wedding_id', $weddingId)->orderBy('id')->pluck('id');
        BudgetCategory::query()
            ->whereIn('id', Budget::query()->whereIn('id', $budgetIds)->select('budget_category_id'))
            ->orWhereIn('id', WeddingVendor::query()->whereIn('id', $vendorIds)->select('budget_category_id'))
            ->orderBy('id')->lockForUpdate()->get(['id']);
        $budgetIds = Budget::query()->where('wedding_id', $weddingId)->orderBy('id')->lockForUpdate()->pluck('id');
        $expenseIds = Expense::query()
            ->where(fn (Builder $query): Builder => $query->whereIn('budget_id', $budgetIds)
                ->orWhereIn('wedding_vendor_id', $vendorIds)->orWhereIn('canonical_vendor_id', $vendorIds))
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $appointmentIds = Appointment::query()
            ->where(fn (Builder $query): Builder => $query->where('wedding_id', $weddingId)->orWhereIn('wedding_vendor_id', $vendorIds))
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $groupIds = RecurrenceGroup::query()->where('wedding_id', $weddingId)->orderBy('id')->lockForUpdate()->pluck('id');
        $resolutionIds = DB::table('vendor_obligation_resolutions')
            ->where('wedding_id_snapshot', $weddingId)
            ->where('cycle_token', (string) $lockedWedding->planning_cycle_version)
            ->orderBy('id')->lockForUpdate()->pluck('id');

        $this->guardIntegrity($weddingId, $eventIds, $guestIds, $budgetIds, $groupIds, $vendorIds);

        $this->deleteEach(GuestMessageDelivery::query()->whereIn('id', $deliveryIds), $deliveryIds->count(), 'Guest removal intents could not be deleted.');
        $this->deleteEach(PhoneVerificationChallenge::query()->whereIn('id', $challengeIds), $challengeIds->count(), 'Guest verification challenges could not be deleted.');
        $this->deleteEach(Rsvp::query()->whereIn('id', $rsvpIds), $rsvpIds->count(), 'Guest responses could not be deleted.');
        DB::table('event_guest')->where(fn ($query) => $query->whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds))->lockForUpdate()->delete();
        DB::table('rundown_items')->whereIn('event_id', $eventIds)->lockForUpdate()->delete();
        DB::table('notifications')->where('wedding_id', $weddingId)->lockForUpdate()->delete();

        $this->deleteEach(Task::query()->where('wedding_id', $weddingId), null, 'Tasks could not be deleted.');
        $this->deleteEach(Expense::query()->whereIn('id', $expenseIds), $expenseIds->count(), 'Expenses could not be deleted.');
        $this->deleteEach(Appointment::query()->whereIn('id', $appointmentIds), $appointmentIds->count(), 'Appointments could not be deleted.');
        $this->deleteEach(RecurrenceGroup::query()->whereIn('id', $groupIds), $groupIds->count(), 'Recurrence groups could not be deleted.');
        if ($resolutionIds->isNotEmpty()
            && DB::table('vendor_obligation_resolutions')->whereIn('id', $resolutionIds)->delete() !== $resolutionIds->count()) {
            throw new RuntimeException('Vendor obligation evidence could not be deleted.');
        }

        $this->deleteEach(Guest::query()->whereIn('id', $guestIds), $guestIds->count(), 'Guests could not be deleted.');
        DB::table('events')->whereIn('id', $eventIds)->lockForUpdate()->delete();
        $this->deleteEach(Checklist::query()->whereIn('id', $checklistIds), $checklistIds->count(), 'Checklist could not be deleted.');
        $this->deleteEach(WeddingVendor::query()->whereIn('id', $vendorIds), $vendorIds->count(), 'Wedding vendors could not be deleted.');
        $this->deleteEach(Budget::query()->whereIn('id', $budgetIds), $budgetIds->count(), 'Budgets could not be deleted.');
        $this->deleteEach(BudgetCategory::query()->where('wedding_id', $weddingId), null, 'Custom budget categories could not be deleted.');

        $this->deleteEach(WeddingMember::query()->where('wedding_id', $weddingId)->where('role', '!=', 'owner'), null, 'Wedding members could not be removed.');
        $now = now('UTC');
        $pendingInvitations = WeddingInvitation::query()->where('wedding_id', $weddingId)->whereNull('accepted_at')->whereNull('revoked_at')->orderBy('id')->lockForUpdate()->get();
        foreach ($pendingInvitations as $invitation) {
            $invitation->forceFill(['revoked_at' => $now, 'updated_at' => $now]);
            if (! $invitation->save()) {
                throw new RuntimeException('Pending wedding invitations could not be revoked.');
            }
        }

        $this->verifyClean($weddingId, $eventIds, $guestIds, $budgetIds);
    }

    /**
     * @param  Collection<int, int|string>  $eventIds
     * @param  Collection<int, int|string>  $guestIds
     * @param  Collection<int, int|string>  $budgetIds
     * @param  Collection<int, int|string>  $groupIds
     * @param  Collection<int, int|string>  $vendorIds
     */
    private function guardIntegrity(int $weddingId, $eventIds, $guestIds, $budgetIds, $groupIds, $vendorIds): void
    {
        $foreignTaskChecklist = DB::table('tasks')
            ->join('checklists', 'checklists.id', '=', 'tasks.checklist_id')
            ->where(fn ($query) => $query->where('tasks.wedding_id', $weddingId)->orWhere('checklists.wedding_id', $weddingId))
            ->whereColumn('tasks.wedding_id', '!=', 'checklists.wedding_id')
            ->exists();
        $foreignTaskEvent = DB::table('tasks')
            ->join('events', 'events.id', '=', 'tasks.event_id')
            ->where(fn ($query) => $query->where('tasks.wedding_id', $weddingId)->orWhere('events.wedding_id', $weddingId))
            ->whereColumn('tasks.wedding_id', '!=', 'events.wedding_id')
            ->exists();
        $foreignExpenseVendor = DB::table('expenses')
            ->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
            ->join('wedding_vendors', 'wedding_vendors.id', '=', 'expenses.wedding_vendor_id')
            ->where(fn ($query) => $query->where('wedding_vendors.wedding_id', $weddingId)->orWhere('budgets.wedding_id', $weddingId))
            ->whereColumn('budgets.wedding_id', '!=', 'wedding_vendors.wedding_id')
            ->exists();
        $foreignCanonicalExpenseVendor = DB::table('expenses')
            ->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
            ->join('wedding_vendors', 'wedding_vendors.id', '=', 'expenses.canonical_vendor_id')
            ->where(fn ($query) => $query->where('wedding_vendors.wedding_id', $weddingId)->orWhere('budgets.wedding_id', $weddingId))
            ->whereColumn('budgets.wedding_id', '!=', 'wedding_vendors.wedding_id')
            ->exists();
        $foreignVendorBudget = DB::table('wedding_vendors')
            ->join('budgets', 'budgets.id', '=', 'wedding_vendors.budget_id')
            ->where(fn ($query) => $query->where('wedding_vendors.wedding_id', $weddingId)->orWhere('budgets.wedding_id', $weddingId))
            ->whereColumn('budgets.wedding_id', '!=', 'wedding_vendors.wedding_id')
            ->exists();
        $foreignAppointmentVendor = DB::table('appointments')
            ->join('wedding_vendors', 'wedding_vendors.id', '=', 'appointments.wedding_vendor_id')
            ->where(fn ($query) => $query->where('wedding_vendors.wedding_id', $weddingId)->orWhere('appointments.wedding_id', $weddingId))
            ->whereColumn('appointments.wedding_id', '!=', 'wedding_vendors.wedding_id')
            ->exists();
        $foreignAppointmentGroup = DB::table('appointments')
            ->join('recurrence_groups', 'recurrence_groups.id', '=', 'appointments.recurrence_group_id')
            ->where(fn ($query) => $query->where('recurrence_groups.wedding_id', $weddingId)->orWhere('appointments.wedding_id', $weddingId))
            ->whereColumn('appointments.wedding_id', '!=', 'recurrence_groups.wedding_id')
            ->exists();
        $foreignBudgetCategory = DB::table('budgets')
            ->join('budget_categories', 'budget_categories.id', '=', 'budgets.budget_category_id')
            ->where(fn ($query) => $query->where('budgets.wedding_id', $weddingId)->orWhere('budget_categories.wedding_id', $weddingId))
            ->whereNotNull('budget_categories.wedding_id')
            ->whereColumn('budgets.wedding_id', '!=', 'budget_categories.wedding_id')
            ->exists();
        $foreignVendorCategory = DB::table('wedding_vendors')
            ->join('budget_categories', 'budget_categories.id', '=', 'wedding_vendors.budget_category_id')
            ->where(fn ($query) => $query->where('wedding_vendors.wedding_id', $weddingId)->orWhere('budget_categories.wedding_id', $weddingId))
            ->whereNotNull('budget_categories.wedding_id')
            ->whereColumn('wedding_vendors.wedding_id', '!=', 'budget_categories.wedding_id')
            ->exists();
        $eventGuestAnomaly = DB::table('event_guest')
            ->where(fn ($query) => $query->whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds))
            ->where(function ($query) use ($eventIds, $guestIds): void {
                $query->where(fn ($pair) => $pair->whereIn('event_id', $eventIds)->whereNotIn('guest_id', $guestIds))
                    ->orWhere(fn ($pair) => $pair->whereIn('guest_id', $guestIds)->whereNotIn('event_id', $eventIds));
            })->exists();
        $foreignChallengeIn = PhoneVerificationChallenge::query()
            ->where('wedding_id', '!=', $weddingId)
            ->whereIn('reconfirmation_guest_id', $guestIds)
            ->exists();
        $foreignChallengeOut = PhoneVerificationChallenge::query()
            ->where('wedding_id', $weddingId)
            ->whereNotNull('reconfirmation_guest_id')
            ->whereNotIn('reconfirmation_guest_id', $guestIds)
            ->exists();

        if ($foreignTaskChecklist || $foreignTaskEvent || $foreignExpenseVendor || $foreignCanonicalExpenseVendor || $foreignVendorBudget
            || $foreignAppointmentVendor || $foreignAppointmentGroup
            || $foreignBudgetCategory || $foreignVendorCategory || $eventGuestAnomaly || $foreignChallengeIn || $foreignChallengeOut) {
            throw new RuntimeException('Wedding cycle data is inconsistent.');
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function deleteEach(Builder $query, ?int $expected, string $failure): void
    {
        $found = 0;
        $query->chunkById(500, function (Collection $rows) use (&$found, $failure): void {
            foreach ($rows as $row) {
                if (! $row->delete()) {
                    throw new RuntimeException($failure);
                }
                $found++;
            }
        }, 'id');
        if ($expected !== null && $found !== $expected) {
            throw new RuntimeException($failure);
        }
    }

    /**
     * @param  Collection<int, int|string>  $eventIds
     * @param  Collection<int, int|string>  $guestIds
     * @param  Collection<int, int|string>  $budgetIds
     */
    private function verifyClean(int $weddingId, $eventIds, $guestIds, $budgetIds): void
    {
        $remaining = [
            DB::table('events')->whereIn('id', $eventIds)->count(),
            DB::table('rundown_items')->whereIn('event_id', $eventIds)->count(),
            DB::table('event_guest')->where(fn ($query) => $query->whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds))->count(),
            DB::table('notifications')->where('wedding_id', $weddingId)->count(),
            Task::query()->where('wedding_id', $weddingId)->count(),
            Expense::query()->whereIn('budget_id', $budgetIds)->count(),
            Appointment::query()->where('wedding_id', $weddingId)->count(),
            Guest::query()->whereIn('id', $guestIds)->count(),
            Rsvp::query()->whereIn('guest_id', $guestIds)->count(),
            GuestMessageDelivery::query()->whereIn('guest_id', $guestIds)->count(),
            PhoneVerificationChallenge::query()->where('wedding_id', $weddingId)->count(),
            Checklist::query()->where('wedding_id', $weddingId)->count(),
            Budget::query()->whereIn('id', $budgetIds)->count(),
            RecurrenceGroup::query()->where('wedding_id', $weddingId)->count(),
            WeddingVendor::query()->where('wedding_id', $weddingId)->count(),
            BudgetCategory::query()->where('wedding_id', $weddingId)->count(),
            WeddingMember::query()->where('wedding_id', $weddingId)->where('role', '!=', 'owner')->count(),
            WeddingInvitation::query()->where('wedding_id', $weddingId)->whereNull('accepted_at')->whereNull('revoked_at')->count(),
        ];
        foreach ($remaining as $count) {
            if ($count !== 0) {
                throw new RuntimeException('Wedding cycle data cleanup could not be completed safely.');
            }
        }
    }
}
