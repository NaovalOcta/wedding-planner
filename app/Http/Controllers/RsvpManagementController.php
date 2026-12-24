<?php

namespace App\Http\Controllers;

use App\Actions\Guests\ListWeddingRsvps;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Http\Requests\Guests\GuestManagementRequest;
use App\Models\Wedding;
use Inertia\Inertia;
use Inertia\Response;

class RsvpManagementController extends Controller
{
    public function index(GuestManagementRequest $request, Wedding $wedding, ListWeddingRsvps $read): Response
    {
        $data = $read->handle($request->user(), $wedding, $request->validated());
        request()->attributes->set(ResolveNavigationContext::class, $wedding);

        return Inertia::render('project/rsvp/rsvp-manage', [
            'weddingId' => (string) $wedding->id,
            'indexUrl' => route('weddings.rsvps.index', ['wedding' => $wedding], false),
            'guestRouteTemplates' => $this->guestRouteTemplates($wedding),
            ...$data,
        ]);
    }

    /** @return array<string, string> */
    private function guestRouteTemplates(Wedding $wedding): array
    {
        return ['override' => route('weddings.guests.override', [$wedding, '__GUEST__'], false)];
    }
}
