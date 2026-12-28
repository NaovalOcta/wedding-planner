<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\User;
use App\Models\Wedding;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Authorized read model for the internal RSVP Management listing.
 * Shares the Wedding-scoped query contract with the Guest listing and exports.
 * Lists guests that have an RSVP response (including dormant pending responses).
 */
class ListWeddingRsvps
{
    public function __construct(private ResolveGuestMembership $membership, private BuildWeddingGuestQuery $builder, private GuestRsvpEligibility $eligibility) {}

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function handle(User $actor, Wedding $parent, array $filters): array
    {
        if (array_diff(array_keys($filters), ['search', 'state', 'sort', 'direction', 'page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Unsupported filter.']);
        }
        Validator::make($filters, ['search' => ['nullable', 'string', 'max:255'], 'state' => ['nullable', 'in:active,hadir,tidak_hadir,without_rsvp,removed,pending'],
            'sort' => ['nullable', 'in:name,created_at,id'], 'direction' => ['nullable', 'in:asc,desc'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']])->validate();

        return DB::transaction(function () use ($actor, $parent, $filters): array {
            $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if (! $actor->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            if (! (new WeddingPolicy($this->membership))->view($actor, $wedding)) {
                throw new AuthorizationException;
            }
            $owner = $this->membership->handle($actor, $wedding)?->role === 'owner';
            $manageable = $this->eligibility->manageable($owner, $wedding);

            $query = $this->builder->handle($wedding, $filters, $owner)->whereHas('rsvp');
            $total = (clone $query)->reorder()->count();
            $page = max(1, (int) ($filters['page'] ?? 1));
            $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
            $rows = $query->with('rsvp')->skip(($page - 1) * $perPage)->take($perPage)->get();
            $serialized = $rows->map(fn (Guest $guest): array => $this->serialize($guest, $owner, $manageable))->values()->all();

            return ['planningCycleVersion' => $wedding->planning_cycle_version,
                'rsvps' => ['data' => $serialized, 'total' => $total, 'current_page' => $page, 'per_page' => $perPage, 'last_page' => max(1, (int) ceil($total / $perPage))],
                'statistics' => $this->builder->statistics($wedding),
                'permissions' => ['manage' => $owner, 'capabilities' => ['view' => true, 'updateSettings' => $manageable]],
                'filters' => $filters];
        }, 3);
    }

    /** @return array<string,mixed> */
    private function serialize(Guest $guest, bool $owner, bool $manageable): array
    {
        $rsvp = $guest->rsvp;
        $attendance = $guest->requires_reconfirmation ? 'pending' : (string) $rsvp->attendance_status;
        $phone = $owner
            ? ($guest->phone_normalized ?? $guest->phone_number)
            : ($guest->phone_normalized === null ? null : GuestReadData::mask($guest->phone_normalized));

        return ['rsvp_id' => (string) $rsvp->id, 'guest_id' => (string) $guest->id,
            'guest_name' => $guest->name, 'relationship' => $guest->relationship, 'phone' => $phone,
            'attendance_status' => $attendance, 'pax_confirmed' => $rsvp->pax_confirmed,
            'responded_at' => $rsvp->responded_at?->toIso8601String(), 'confirmed_at' => $rsvp->confirmed_at?->toIso8601String(),
            'capabilities' => ['overrideRsvp' => $manageable && $this->eligibility->overrideEligible($guest, $rsvp)]];
    }
}
