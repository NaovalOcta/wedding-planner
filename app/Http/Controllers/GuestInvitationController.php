<?php

namespace App\Http\Controllers;

use App\Actions\Guests\ManageGuestInvitation;
use App\Http\Requests\Guests\GuestInvitationRequest;
use App\Models\Wedding;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class GuestInvitationController extends Controller
{
    public function store(GuestInvitationRequest $request, Wedding $wedding, ManageGuestInvitation $manage): JsonResponse
    {
        return $this->credential($request, $wedding, $manage, 'generate');
    }

    public function copy(GuestInvitationRequest $request, Wedding $wedding, ManageGuestInvitation $manage): JsonResponse
    {
        return $this->credential($request, $wedding, $manage, 'copy');
    }

    public function regenerate(GuestInvitationRequest $request, Wedding $wedding, ManageGuestInvitation $manage): JsonResponse
    {
        return $this->credential($request, $wedding, $manage, 'regenerate');
    }

    private function credential(GuestInvitationRequest $request, Wedding $wedding, ManageGuestInvitation $manage, string $operation): JsonResponse
    {
        try {
            $credential = $manage->handle($request->user(), $wedding, $operation, $request->integer('expected_generation'));
        } catch (ValidationException $exception) {
            return response()->json(['message' => $exception->errors()['invitation'][0] ?? 'Invitation operation is unavailable.'], 409);
        }

        return response()->json(['url' => route('guest-invitations.show', ['token' => $credential['token']]),
            'generation' => $credential['generation'], 'expires_at' => $credential['expires_at']]);
    }
}
