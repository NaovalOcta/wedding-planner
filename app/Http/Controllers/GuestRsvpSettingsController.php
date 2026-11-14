<?php

namespace App\Http\Controllers;

use App\Actions\Guests\GuestRsvpEligibility;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\UpdateGuestRsvpSettings;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Actions\Weddings\ResolveWeddingMembership;
use App\Http\Requests\Guests\UpdateGuestRsvpSettingsRequest;
use App\Models\Wedding;
use App\Policies\WeddingPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GuestRsvpSettingsController extends Controller
{
    /**
     * Render the internal RSVP Settings page. Read access follows the Wedding
     * view policy; Settings mutation and invitation controls remain Owner-only.
     * Never discloses the plaintext invitation link in shared props.
     */
    public function show(Request $request, Wedding $wedding, ResolveWeddingMembership $membership, ManageGuestInvitation $invitation): Response
    {
        abort_unless((new WeddingPolicy($membership))->view($request->user(), $wedding), 403);
        $request->attributes->set(ResolveNavigationContext::class, $wedding);

        $owner = $membership->handle($request->user(), $wedding)?->role === 'owner';
        $manageable = app(GuestRsvpEligibility::class)->manageable($owner, $wedding);
        $invitationMetadata = $owner ? $invitation->metadata($request->user(), $wedding) : null;

        return Inertia::render('project/rsvp/rsvp-setting', [
            'weddingId' => (string) $wedding->id,
            'planningCycleVersion' => (string) $wedding->planning_cycle_version,
            'settings' => [
                'max_pax_per_rsvp' => $wedding->rsvp_max_pax,
                'capacity' => $wedding->rsvp_capacity_enabled ? (int) $wedding->rsvp_capacity : 0,
                'rsvp_deadline_days_before' => $wedding->rsvp_deadline_days_before,
            ],
            'invitation' => $invitationMetadata,
            'invitationTemplates' => [
                'generate' => route('weddings.guest-invitation.store', ['wedding' => $wedding], false),
                'copy' => route('weddings.guest-invitation.copy', ['wedding' => $wedding], false),
                'regenerate' => route('weddings.guest-invitation.regenerate', ['wedding' => $wedding], false),
            ],
            'updateSettingsTemplate' => route('weddings.rsvp-settings.update', ['wedding' => $wedding], false),
            'permissions' => ['manage' => $owner, 'capabilities' => [
                'view' => true,
                'updateSettings' => $manageable,
                'copyLink' => (bool) ($invitationMetadata['can_copy'] ?? false),
                'regenerateLink' => (bool) (($invitationMetadata['can_regenerate'] ?? false) || ($invitationMetadata['can_generate'] ?? false)),
            ]],
        ]);
    }

    public function update(UpdateGuestRsvpSettingsRequest $request, Wedding $wedding, UpdateGuestRsvpSettings $update): JsonResponse|RedirectResponse
    {
        $update->handle($request->user(), $wedding, [
            'capacity' => $request->integer('capacity'),
            'max_pax_per_rsvp' => $request->integer('max_pax_per_rsvp'),
            'rsvp_deadline_days_before' => $request->integer('rsvp_deadline_days_before'),
            'expected_cycle' => $request->string('expected_cycle')->toString(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['state' => 'saved']);
        }

        $filters = [];
        if ($request->query('return_to') === 'guests') {
            $validator = validator($request->query(), [
                'search' => ['nullable', 'string', 'max:255'],
                'state' => ['nullable', 'in:active,hadir,tidak_hadir,without_rsvp,removed,pending'],
                'sort' => ['nullable', 'in:name,created_at,id'],
                'direction' => ['nullable', 'in:asc,desc'],
                'page' => ['integer', 'min:1'],
                'per_page' => ['integer', 'between:1,100'],
            ]);
            if (! $validator->fails()) {
                $filters = $validator->validated();
            }
        }

        return to_route('weddings.guests.index', ['wedding' => $wedding, ...$filters]);
    }
}
