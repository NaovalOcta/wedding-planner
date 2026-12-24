<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Http\Request;

/**
 * Testing-only Inertia root view swap: the production middleware would
 * otherwise force the Vite-requiring 'app' template, and no built Event
 * pages exist yet (frontend scope). Auth, guards, props and component
 * name assertions still execute for real; the page simply renders
 * without assets. Applied to the container before the request.
 */
function useInertiaTestingView(): void
{
    $override = new class extends HandleInertiaRequests
    {
        public function rootView(Request $request): string
        {
            return 'inertia-testing';
        }
    };
    app()->instance(HandleInertiaRequests::class, $override);
}

/** @return array{User, Wedding} */
function eventContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_date' => '2027-01-15', 'wedding_end_date' => '2027-01-16']);
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

/**
 * The canonical unsigned cycle epoch of the given locked-in Wedding.
 * Tests must pass this explicitly; helpers never inject it automatically
 * into stale or malformed negative-case payloads.
 */
function eventCycle(Wedding $wedding): string
{
    return (string) ($wedding->fresh()->planning_cycle_version ?? '');
}

/** @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function eventInput(array $overrides = []): array
{
    return [...['title' => 'Reception', 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T12:00', 'location' => 'Hall'], ...$overrides];
}
