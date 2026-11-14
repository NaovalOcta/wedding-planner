<?php

namespace App\Http\Controllers;

use App\Actions\Guests\GuestOtpTransport;
use App\Actions\Guests\GuestRsvpSession;
use App\Actions\Guests\IssueGuestPhoneChallenge;
use App\Actions\Guests\VerifyGuestPhone;
use App\Http\Requests\Guests\IssueGuestPhoneRequest;
use App\Http\Requests\Guests\VerifyGuestPhoneRequest;
use App\Models\Wedding;
use Illuminate\Http\JsonResponse;

class GuestPhoneChallengeController extends Controller
{
    public function store(IssueGuestPhoneRequest $request, GuestRsvpSession $session, IssueGuestPhoneChallenge $issue): JsonResponse
    {
        $context = $session->get($request);
        $previousId = $request->validated('challenge_id');
        abort_if($previousId !== null && ($context['challenge_id'] ?? null) !== $previousId, 409, 'The verification flow changed.');
        $result = $issue->handle(Wedding::query()->findOrFail($context['wedding_id']), $context['invitation'], $request->string('phone_number')->toString(),
            $context['binding'], $request->string('purpose')->toString(), $request->ip() ?? '', $context['planning_cycle'], $previousId);
        unset($context['proof']);
        $context['challenge_id'] = $result['challenge_id'];
        $context['purpose'] = $request->string('purpose')->toString();
        $session->put($request, $context);

        return response()->json($result);
    }

    public function verify(VerifyGuestPhoneRequest $request, GuestRsvpSession $session, VerifyGuestPhone $verify, GuestOtpTransport $transport): JsonResponse
    {
        $transport->assertAvailable();
        $context = $session->get($request);
        $challengeId = $request->string('challenge_id')->toString();
        abort_unless(($context['challenge_id'] ?? null) === $challengeId && is_string($context['purpose'] ?? null), 409, 'The verification flow changed.');
        $result = $verify->handle(Wedding::query()->findOrFail($context['wedding_id']), $context['invitation'], $challengeId, $context['binding'], $context['purpose'], $request->string('code')->toString(), $context['planning_cycle']);
        $context['proof'] = $result['proof'];
        $session->put($request, $context);

        return response()->json(['state' => 'verified', 'expires_at' => $result['expires_at'], 'server_now' => now('UTC')->toIso8601String()]);
    }
}
