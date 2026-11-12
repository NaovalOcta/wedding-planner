<?php

namespace App\Http\Controllers;

use App\Actions\Guests\CorrectGuestName;
use App\Actions\Guests\GuestRemovalReasons;
use App\Actions\Guests\ListWeddingGuests;
use App\Actions\Guests\LockGuestAdministration;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Guests\OverrideGuestRsvp;
use App\Actions\Guests\UpdateGuestCapacity;
use App\Http\Requests\Guests\GuestManagementRequest;
use App\Models\Guest;
use App\Models\Wedding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GuestManagementController extends Controller
{
    public function index(GuestManagementRequest $request, Wedding $wedding, ListWeddingGuests $read): Response
    {
        return Inertia::render('guests/index', ['weddingId' => $wedding->id, ...$read->handle($request->user(), $wedding, $request->validated())]);
    }

    public function show(GuestManagementRequest $request, Wedding $wedding, Guest $guest, ListWeddingGuests $read, GuestRemovalReasons $reasons): Response
    {
        $data = $read->handle($request->user(), $wedding, $request->validated(), $guest->id);

        return Inertia::render('guests/show', ['weddingId' => $wedding->id, ...$data, 'removalReasons' => $data['permissions']['manage'] ? $reasons->all() : []]);
    }

    public function name(GuestManagementRequest $request, Wedding $wedding, Guest $guest, CorrectGuestName $correct): JsonResponse|RedirectResponse
    {
        $correct->handle($request->user(), $wedding, $guest, $request->validated());

        return $this->done($request, $wedding);
    }

    public function capacity(GuestManagementRequest $request, Wedding $wedding, UpdateGuestCapacity $update): JsonResponse|RedirectResponse
    {
        $update->handle($request->user(), $wedding, ['max_pax_per_rsvp' => $request->integer('max_pax_per_rsvp'), 'capacity_enabled' => $request->boolean('capacity_enabled'), 'capacity' => $request->filled('capacity') ? $request->integer('capacity') : null]);

        return $this->done($request, $wedding);
    }

    public function override(GuestManagementRequest $request, Wedding $wedding, Guest $guest, OverrideGuestRsvp $override): JsonResponse|RedirectResponse
    {
        $override->handle($request->user(), $wedding, $guest, ['attendance_status' => $request->string('attendance_status')->toString(), 'pax_confirmed' => $request->integer('pax_confirmed')]);

        return $this->done($request, $wedding);
    }

    public function preview(GuestManagementRequest $request, Wedding $wedding, Guest $guest, LockGuestAdministration $lock, GuestRemovalReasons $reasons): JsonResponse
    {
        $preview = DB::transaction(function () use ($request, $wedding, $guest, $lock, $reasons): array {
            $wedding = $lock->handle($request->user(), $wedding);
            Guest::query()->where('wedding_id', $wedding->id)->lockForUpdate()->findOrFail($guest->id);

            return $reasons->get($request->string('reason_code')->toString());
        }, 3);

        return response()->json($preview);
    }

    public function remove(GuestManagementRequest $request, Wedding $wedding, Guest $guest, ManageGuestModeration $moderate): JsonResponse|RedirectResponse
    {
        $moderate->handle($request->user(), $wedding, $guest, 'remove', $request->string('reason_code')->toString());

        return $this->done($request, $wedding);
    }

    public function restore(GuestManagementRequest $request, Wedding $wedding, Guest $guest, ManageGuestModeration $moderate): JsonResponse|RedirectResponse
    {
        $moderate->handle($request->user(), $wedding, $guest, 'restore');

        return $this->done($request, $wedding);
    }

    public function reissue(GuestManagementRequest $request, Wedding $wedding, Guest $guest, ManageGuestModeration $moderate): JsonResponse|RedirectResponse
    {
        $moderate->handle($request->user(), $wedding, $guest, 'reissue');

        return $this->done($request, $wedding);
    }

    private function done(GuestManagementRequest $request,Wedding $wedding): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() && ! $request->header('X-Inertia') ? response()->json(['state' => 'saved']) : to_route('weddings.guests.index',$wedding);
    }
}
