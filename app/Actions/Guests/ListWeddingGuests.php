<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\User;
use App\Models\Wedding;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ListWeddingGuests
{
    public function __construct(private ResolveGuestMembership $membership, private BuildWeddingGuestQuery $builder) {}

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
            $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if (! $actor->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            if (! (new WeddingPolicy($this->membership))->view($actor, $wedding)) {
                throw new AuthorizationException;
            }
            $owner = $this->membership->handle($actor, $wedding)?->role === 'owner';
            $manageable = app(GuestRsvpEligibility::class)->manageable($owner, $wedding);
            $reconfirmationAllowed = false;
            if ($manageable) {
                try {
                    app(GuestReconfirmationGrant::class)->eligible($wedding, now('UTC'));
                    $reconfirmationAllowed = true;
                } catch (ValidationException) {
                    $reconfirmationAllowed = false;
                }
            }
            $query = $this->builder->handle($wedding, $filters, $owner);
            if ($guestId !== null) {
                $query->where('guests.id', $guestId);
            }
            $filteredTotal = (clone $query)->reorder()->count();
            if ($guestId !== null && $filteredTotal === 0) {
                abort(404);
            }
            $page = $guestId === null ? max(1, (int) ($filters['page'] ?? 1)) : 1;
            $perPage = $guestId === null ? max(1, min(100, (int) ($filters['per_page'] ?? 25))) : 1;
            $rows = $query->with('rsvp')->skip(($page - 1) * $perPage)->take($perPage)->get();
            $deliveries = [];
            if ($owner && $rows->isNotEmpty()) {
                $deliveries = GuestMessageDelivery::query()
                    ->whereIn('guest_id', $rows->modelKeys())
                    ->get()
                    ->keyBy(fn (GuestMessageDelivery $delivery): string => $delivery->guest_id.':'.$delivery->moderation_version)
                    ->all();
            }
            $stats = $this->builder->statistics($wedding);
            $stats['configured_capacity'] = $wedding->rsvp_capacity;
            $stats['capacity_enabled'] = $wedding->rsvp_capacity_enabled;
            $stats['used_capacity'] = $stats['attending_people'];
            $stats['remaining_capacity'] = $wedding->rsvp_capacity_enabled && $wedding->rsvp_capacity !== null ? max(0, $wedding->rsvp_capacity - $stats['attending_people']) : null;
            $serialized = $rows->map(fn (Guest $guest): array => $this->serialize($guest, $owner, $manageable, $reconfirmationAllowed, $deliveries))->values()->all();

            return ['planningCycleVersion' => $wedding->planning_cycle_version, 'guests' => ['data' => $serialized, 'total' => $filteredTotal, 'current_page' => $page, 'per_page' => $perPage, 'last_page' => max(1, (int) ceil($filteredTotal / $perPage))],
                'statistics' => $stats, 'settings' => ['max_pax_per_rsvp' => $wedding->rsvp_max_pax, 'capacity' => $wedding->rsvp_capacity_enabled ? (int) $wedding->rsvp_capacity : 0, 'rsvp_deadline_days_before' => $wedding->rsvp_deadline_days_before],
                'permissions' => ['manage' => $owner, 'capabilities' => ['view' => true, 'updateSettings' => $manageable, 'copyLink' => false, 'regenerateLink' => false, 'bulkRemove' => $manageable, 'export' => $owner]], 'filters' => $filters];
        }, 3);
    }

    /**
     * @param  array<string, GuestMessageDelivery>  $deliveries
     * @return array<string,mixed>
     */
    private function serialize(Guest $guest, bool $owner, bool $manageable, bool $reconfirmationAllowed, array $deliveries = []): array
    {
        $r = $guest->rsvp;
        $overrideEligible = app(GuestRsvpEligibility::class)->overrideEligible($guest, $r);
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
            $data['delivery_status'] = $deliveries[$guest->id.':'.$guest->moderation_version]->state ?? 'not_configured';
            $data['change_count'] = $r?->change_count;
            $data['reconfirmation_expires_at'] = $guest->reconfirmation_expires_at?->toIso8601String();
        }

        return $data;
    }
}
