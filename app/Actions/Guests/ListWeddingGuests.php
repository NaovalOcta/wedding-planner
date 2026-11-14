<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\DetermineWeddingLifecycleStatus;
use App\Models\Guest;
use App\Models\User;
use App\Models\Wedding;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ListWeddingGuests
{
    public function __construct(private ResolveGuestMembership $membership) {}

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function handle(User $actor, Wedding $parent, array $filters, ?int $guestId = null): array
    {
        if (array_diff(array_keys($filters), ['search', 'state', 'sort', 'direction', 'page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Unsupported filter.']);
        }
        Validator::make($filters, ['search' => ['nullable', 'string', 'max:255'], 'state' => ['nullable', 'in:active,hadir,tidak_hadir,without_rsvp,removed,pending'],
            'sort' => ['nullable', 'in:name,created_at,id'], 'direction' => ['nullable', 'in:asc,desc'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']])->validate();

        return DB::transaction(function () use ($actor, $parent, $filters, $guestId): array {
            $actor = User::query()->whereKey($actor->id)->sharedLock()->firstOrFail();
            if (! $actor->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $wedding = Wedding::query()->sharedLock()->findOrFail($parent->id);
            if (! (new WeddingPolicy($this->membership))->view($actor, $wedding)) {
                throw new AuthorizationException;
            }
            $owner = $this->membership->handle($actor, $wedding)?->role === 'owner';
            $manageable = $owner && in_array($wedding->status, ['Planning', 'In Progress'], true)
                && $wedding->wedding_date !== null && $wedding->wedding_end_date !== null
                && app(DetermineWeddingLifecycleStatus::class)->handle($wedding->wedding_date, $wedding->wedding_end_date, now('UTC')) !== 'Completed';
            $reconfirmationAllowed = false;
            if ($manageable) {
                try {
                    app(GuestReconfirmationGrant::class)->eligible($wedding, now('UTC'));
                    $reconfirmationAllowed = true;
                } catch (ValidationException) {
                    $reconfirmationAllowed = false;
                }
            }
            $all = Guest::query()->where('wedding_id', $wedding->id)->with(['rsvp', 'messageDeliveries'])->orderBy('id')->get();
            $stats = ['registered_groups' => $all->count(), 'attending_groups' => 0, 'declining_groups' => 0, 'without_rsvp' => 0, 'removed_groups' => 0, 'pending_reconfirmation' => 0, 'attending_people' => 0];
            foreach ($all as $guest) {
                if ($guest->removed_at !== null) {
                    $stats['removed_groups']++;
                } elseif ($guest->requires_reconfirmation) {
                    $stats['pending_reconfirmation']++;
                } elseif ($guest->rsvp === null) {
                    $stats['without_rsvp']++;
                } elseif (GuestRsvpCapacity::active($guest, $guest->rsvp)) {
                    if ($guest->rsvp->attendance_status === 'hadir') {
                        $stats['attending_groups']++;
                        $stats['attending_people'] += $guest->rsvp->pax_confirmed;
                    } else {
                        $stats['declining_groups']++;
                    }
                }
            }
            $stats['configured_capacity'] = $wedding->rsvp_capacity;
            $stats['capacity_enabled'] = $wedding->rsvp_capacity_enabled;
            $stats['used_capacity'] = $stats['attending_people'];
            $stats['remaining_capacity'] = $wedding->rsvp_capacity_enabled && $wedding->rsvp_capacity !== null ? max(0, $wedding->rsvp_capacity - $stats['attending_people']) : null;
            $selected = $all->filter(function (Guest $guest) use ($filters, $owner, $guestId): bool {
                if ($guestId !== null && $guest->id !== $guestId) {
                    return false;
                }
                $search = trim((string) ($filters['search'] ?? ''));
                if ($search !== '' && ! str_contains(mb_strtolower($guest->name), mb_strtolower($search))
                    && (! $owner || ! str_contains($guest->phone_normalized ?? $guest->phone_number ?? '', $search))) {
                    return false;
                }
                $active = GuestRsvpCapacity::active($guest, $guest->rsvp);

                return match ($filters['state'] ?? null) {
                    'removed' => $guest->removed_at !== null,
                    'pending' => $guest->removed_at === null && $guest->requires_reconfirmation,
                    'without_rsvp' => $guest->removed_at === null && ! $guest->requires_reconfirmation && $guest->rsvp === null,
                    'active' => $active,
                    'hadir','tidak_hadir' => $active && $guest->rsvp->attendance_status === $filters['state'],
                    default => true,
                };
            });
            if ($guestId !== null && $selected->isEmpty()) {
                abort(404);
            }
            $selected = $selected->sortBy($filters['sort'] ?? 'id', SORT_REGULAR, ($filters['direction'] ?? 'asc') === 'desc')->values();
            $page = $guestId === null ? (int) ($filters['page'] ?? 1) : 1;
            $perPage = $guestId === null ? (int) ($filters['per_page'] ?? 25) : 1;
            $rows = $selected->slice(($page - 1) * $perPage, $perPage)->map(fn (Guest $guest): array => $this->serialize($guest, $owner, $manageable, $reconfirmationAllowed))->values()->all();

            return ['planningCycleVersion' => $wedding->planning_cycle_version, 'guests' => ['data' => $rows, 'total' => $selected->count(), 'current_page' => $page, 'per_page' => $perPage, 'last_page' => max(1, (int) ceil($selected->count() / $perPage))],
                'statistics' => $stats, 'settings' => ['max_pax_per_rsvp' => $wedding->rsvp_max_pax, 'capacity' => $wedding->rsvp_capacity_enabled ? (int) $wedding->rsvp_capacity : 0, 'rsvp_deadline_days_before' => $wedding->rsvp_deadline_days_before],
                'permissions' => ['manage' => $owner, 'capabilities' => ['view' => true, 'updateSettings' => $manageable, 'copyLink' => false, 'regenerateLink' => false, 'bulkRemove' => false, 'export' => false]], 'filters' => $filters];
        }, 3);
    }

    /** @return array<string,mixed> */
    private function serialize(Guest $guest, bool $owner, bool $manageable, bool $reconfirmationAllowed): array
    {
        $r = $guest->rsvp;
        $overrideEligible = $guest->removed_at === null && ! $guest->requires_reconfirmation && $guest->phone_verified_at !== null && $guest->phone_normalized !== null
            && $r !== null && in_array($r->change_count, [0, 1], true) && $r->confirmed_at !== null && $r->pax_confirmed !== null
            && in_array($r->attendance_status, ['hadir', 'tidak_hadir'], true);
        $capabilities = [
            'correctName' => $manageable,
            'overrideRsvp' => $manageable && $overrideEligible,
            'previewRemoval' => $manageable && $guest->removed_at === null,
            'remove' => $manageable && $guest->removed_at === null,
            'restore' => $reconfirmationAllowed && $guest->removed_at !== null,
            'reissue' => $reconfirmationAllowed && $guest->removed_at === null && $guest->requires_reconfirmation && $guest->reconfirmation_consumed_at === null
                && $guest->reconfirmation_expires_at !== null && now('UTC')->greaterThanOrEqualTo($guest->reconfirmation_expires_at),
        ];
        $data = ['capabilities' => $capabilities, 'id' => (string) $guest->id, 'name' => $guest->name, 'relationship' => $guest->relationship, 'created_at' => $guest->created_at?->toIso8601String(), 'phone' => $owner ? ($guest->phone_normalized ?? $guest->phone_number) : ($guest->phone_normalized === null ? null : GuestReadData::mask($guest->phone_normalized)),
            'state' => $guest->removed_at !== null ? 'removed' : ($guest->requires_reconfirmation ? 'pending' : ($r === null ? 'without_rsvp' : (GuestRsvpCapacity::active($guest, $r) ? 'active' : 'requires_review'))),
            'rsvp' => $r === null ? null : ['id' => (string) $r->id, 'attendance_status' => $r->attendance_status, 'pax_confirmed' => $r->pax_confirmed, 'responded_at' => $r->responded_at->toIso8601String(), 'confirmed_at' => $r->confirmed_at?->toIso8601String()]];
        if ($owner) {
            $data['email'] = $guest->email;
            $data['notes'] = $guest->notes;
            $data['removal_reason'] = $guest->removal_reason_code;
            $data['moderation_version'] = $guest->moderation_version;
            $data['delivery_status'] = $guest->messageDeliveries->firstWhere('moderation_version', $guest->moderation_version)->state ?? 'not_configured';
            $data['change_count'] = $r?->change_count;
            $data['reconfirmation_expires_at'] = $guest->reconfirmation_expires_at?->toIso8601String();
        }

        return $data;
    }
}
