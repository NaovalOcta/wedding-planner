<?php

namespace App\Http\Controllers;

use App\Actions\Guests\CorrectGuestName;
use App\Actions\Guests\GuestRemovalReasons;
use App\Actions\Guests\ListWeddingGuests;
use App\Actions\Guests\LockGuestAdministration;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Guests\OverrideGuestRsvp;
use App\Actions\Guests\UpdateGuestCapacity;
use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Http\Requests\Guests\GuestManagementRequest;
use App\Models\Guest;
use App\Models\Wedding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GuestManagementController extends Controller
{
    public function index(GuestManagementRequest $request, Wedding $wedding, ListWeddingGuests $read): Response
    {
        return Inertia::render('guests/index', ['weddingId' => (string) $wedding->id, 'guestRouteTemplates' => $this->guestRouteTemplates($wedding), ...$read->handle($request->user(), $wedding, $request->validated())]);
    }

    public function show(GuestManagementRequest $request, Wedding $wedding, Guest $guest, ListWeddingGuests $read, GuestRemovalReasons $reasons): Response
    {
        $data = $read->handle($request->user(), $wedding, $request->validated(), $guest->id);

        return Inertia::render('guests/show', ['weddingId' => (string) $wedding->id, 'guestRouteTemplates' => $this->guestRouteTemplates($wedding), ...$data, 'removalReasons' => $data['permissions']['manage'] ? $reasons->all() : []]);
    }

    public function name(GuestManagementRequest $request, Wedding $wedding, Guest $guest, CorrectGuestName $correct, LockGuestAdministration $lock, RequireCurrentWeddingCycle $cycle): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($request, $wedding, $guest, $correct, $lock, $cycle): void {
            $lockedWedding = $lock->handle($request->user(), $wedding);
            $cycle->handle($lockedWedding, $request->string('expected_cycle')->toString());
            $correct->handle($request->user(), $lockedWedding, $guest, $request->only('name'));
        }, 3);

        return $this->done($request, $wedding);
    }

    public function capacity(GuestManagementRequest $request, Wedding $wedding, UpdateGuestCapacity $update): JsonResponse|RedirectResponse
    {
        $this->withCurrentCycle($request, $wedding, fn (Wedding $lockedWedding) => $update->handle($request->user(), $lockedWedding, ['max_pax_per_rsvp' => $request->integer('max_pax_per_rsvp'), 'capacity_enabled' => $request->boolean('capacity_enabled'), 'capacity' => $request->filled('capacity') ? $request->integer('capacity') : null]));

        return $this->done($request, $wedding);
    }

    public function override(GuestManagementRequest $request, Wedding $wedding, Guest $guest, OverrideGuestRsvp $override): JsonResponse|RedirectResponse
    {
        $this->withCurrentCycle($request, $wedding, fn (Wedding $lockedWedding) => $override->handle($request->user(), $lockedWedding, $guest, ['attendance_status' => $request->string('attendance_status')->toString(), 'pax_confirmed' => $request->integer('pax_confirmed')]));

        return $this->done($request, $wedding);
    }

    public function preview(GuestManagementRequest $request, Wedding $wedding, Guest $guest, LockGuestAdministration $lock, GuestRemovalReasons $reasons): JsonResponse
    {
        $preview = DB::transaction(function () use ($request, $wedding, $guest, $lock, $reasons): array {
            $wedding = $lock->handle($request->user(), $wedding);
            app(RequireCurrentWeddingCycle::class)->handle($wedding, $request->string('expected_cycle')->toString());
            $lockedGuest = Guest::query()->where('wedding_id', $wedding->id)->lockForUpdate()->findOrFail($guest->id);
            if ($lockedGuest->removed_at !== null) {
                throw ValidationException::withMessages(['guest' => 'Removal preview is unavailable.']);
            }

            return $reasons->get($request->string('reason_code')->toString());
        }, 3);

        return response()->json($preview);
    }

    public function remove(GuestManagementRequest $request, Wedding $wedding, Guest $guest, ManageGuestModeration $moderate): JsonResponse|RedirectResponse
    {
        $this->withCurrentCycle($request, $wedding, fn (Wedding $lockedWedding) => $moderate->handle($request->user(), $lockedWedding, $guest, 'remove', $request->string('reason_code')->toString()));

        return $this->done($request, $wedding);
    }

    public function restore(GuestManagementRequest $request, Wedding $wedding, Guest $guest, ManageGuestModeration $moderate): JsonResponse|RedirectResponse
    {
        $this->withCurrentCycle($request, $wedding, fn (Wedding $lockedWedding) => $moderate->handle($request->user(), $lockedWedding, $guest, 'restore'));

        return $this->done($request, $wedding);
    }

    public function reissue(GuestManagementRequest $request, Wedding $wedding, Guest $guest, ManageGuestModeration $moderate): JsonResponse|RedirectResponse
    {
        $this->withCurrentCycle($request, $wedding, fn (Wedding $lockedWedding) => $moderate->handle($request->user(), $lockedWedding, $guest, 'reissue'));

        return $this->done($request, $wedding);
    }

    private function withCurrentCycle(GuestManagementRequest $request, Wedding $wedding, callable $operation): void
    {
        DB::transaction(function () use ($request, $wedding, $operation): void {
            $lockedWedding = app(LockGuestAdministration::class)->handle($request->user(), $wedding);
            app(RequireCurrentWeddingCycle::class)->handle($lockedWedding, $request->string('expected_cycle')->toString());
            $operation($lockedWedding);
        }, 3);
    }

    /** @return array<string, string> */
    private function guestRouteTemplates(Wedding $wedding): array
    {
        $templates = ['index' => route('weddings.guests.index', $wedding, false), 'capacity' => route('weddings.guests.capacity', $wedding, false)];
        foreach (['show', 'name', 'override', 'preview', 'remove', 'restore', 'reissue'] as $operation) {
            $templates[$operation] = route('weddings.guests.'.$operation, [$wedding, '__GUEST__'], false);
        }

        return $templates;
    }

    private function done(GuestManagementRequest $request, Wedding $wedding): JsonResponse|RedirectResponse
    {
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
