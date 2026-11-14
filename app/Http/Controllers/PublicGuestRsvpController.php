<?php

namespace App\Http\Controllers;

use App\Actions\Guests\ChangeGuestRsvp;
use App\Actions\Guests\GuestOtpTransport;
use App\Actions\Guests\GuestRsvpSession;
use App\Actions\Guests\PublicGuestInvitation;
use App\Actions\Guests\ReadGuestRsvp;
use App\Actions\Guests\ReconfirmGuestRsvp;
use App\Actions\Guests\SubmitGuestRsvp;
use App\Http\Requests\Guests\ChangeGuestRsvpRequest;
use App\Http\Requests\Guests\SubmitGuestRsvpRequest;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PublicGuestRsvpController extends Controller
{
    public function enter(Request $request, #[\SensitiveParameter] string $token, PublicGuestInvitation $invitation, GuestRsvpSession $session): RedirectResponse
    {
        try {
            $wedding = $invitation->resolve($token);
            $invitation->handle($wedding, $token);
            $session->enter($request, $wedding, $token);
        } catch (ValidationException|ModelNotFoundException) {
            $request->session()->forget('guest_rsvp');
        }

        return to_route('guest-rsvp.show');
    }

    public function show(Request $request, GuestRsvpSession $session, PublicGuestInvitation $invitation): Response
    {
        try {
            $context = $session->available($request);
            if ($context === null) {
                $data = ['state' => 'unavailable'];
            } else {
                $wedding = Wedding::query()->find($context['wedding_id']);
                if ($wedding !== null && $wedding->planning_cycle_version !== $context['planning_cycle']) {
                    // Authority bound to a previous planning cycle no longer applies; forget it.
                    $request->session()->forget('guest_rsvp');
                    $wedding = null;
                }
                $data = $wedding === null ? ['state' => 'unavailable'] : $invitation->handle($wedding, $context['invitation']);
            }
        } catch (ValidationException|ModelNotFoundException) {
            $data = ['state' => 'unavailable'];
        }

        return Inertia::render('guest-invitations/show', ['invitation' => $data, 'status' => $request->session()->get('guest_rsvp_status')]);
    }

    public function own(Request $request, GuestRsvpSession $session, ReadGuestRsvp $read): JsonResponse
    {
        $context = $session->authority($request);

        return response()->json($read->handle(Wedding::query()->findOrFail($context['wedding_id']), $context['challenge_id'], $context['proof'], $context['binding'], $context['invitation'], $context['planning_cycle']));
    }

    public function store(SubmitGuestRsvpRequest $request, GuestRsvpSession $session, SubmitGuestRsvp $submit, GuestOtpTransport $transport): RedirectResponse
    {
        $transport->assertAvailable();
        $context = $session->authority($request, $request->string('challenge_id')->toString());
        abort_unless($context['purpose'] === 'initial', 403, 'Initial-purpose verification is required.');
        $result = $submit->handle(Wedding::query()->findOrFail($context['wedding_id']), $context['invitation'], $context['challenge_id'], $context['proof'], $context['binding'], $request->string('operation_id')->toString(),
            ['name' => $request->string('name')->toString(), 'attendance_status' => $request->string('attendance_status')->toString(), 'pax_confirmed' => $request->integer('pax_confirmed')], $context['planning_cycle']);

        return to_route('guest-rsvp.show')->with('guest_rsvp_status', $result['state']);
    }

    public function reconfirm(ChangeGuestRsvpRequest $request, GuestRsvpSession $session, ReconfirmGuestRsvp $reconfirm, GuestOtpTransport $transport): RedirectResponse
    {
        $transport->assertAvailable();
        $context = $session->authority($request, $request->string('challenge_id')->toString());
        abort_unless($context['purpose'] === 'reconfirm', 403, 'Reconfirmation-purpose verification is required.');
        $result = $reconfirm->handle(Wedding::query()->findOrFail($context['wedding_id']), $context['invitation'], $context['challenge_id'], $context['proof'], $context['binding'], $request->string('operation_id')->toString(),
            ['attendance_status' => $request->string('attendance_status')->toString(), 'pax_confirmed' => $request->integer('pax_confirmed')], $context['planning_cycle']);

        return to_route('guest-rsvp.show')->with('guest_rsvp_status', $result['state']);
    }

    public function update(ChangeGuestRsvpRequest $request, GuestRsvpSession $session, ChangeGuestRsvp $change, GuestOtpTransport $transport): RedirectResponse
    {
        $transport->assertAvailable();
        $context = $session->authority($request, $request->string('challenge_id')->toString());
        abort_unless($context['purpose'] === 'change', 403, 'Change-purpose verification is required.');
        $result = $change->handle(Wedding::query()->findOrFail($context['wedding_id']), $context['invitation'], $context['challenge_id'], $context['proof'], $context['binding'], $request->string('operation_id')->toString(),
            ['attendance_status' => $request->string('attendance_status')->toString(), 'pax_confirmed' => $request->integer('pax_confirmed')], $context['planning_cycle']);

        return to_route('guest-rsvp.show')->with('guest_rsvp_status', $result['state']);
    }
}
