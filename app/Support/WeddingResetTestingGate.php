<?php

namespace App\Support;

use App\Models\Wedding;
use Illuminate\Support\Facades\Route;

/**
 * Single source of truth for the testing-only Wedding Reset seam.
 *
 * Both conditions are required and fail closed by default:
 *   - config('wedding-reset.testing_only') is true, and
 *   - the application environment is exactly `testing`.
 *
 * Local, staging and production runtime can never enable the route or the
 * UI capability through this gate, regardless of the flag value.
 */
final class WeddingResetTestingGate
{
    public static function enabled(): bool
    {
        return ! app()->configurationIsCached()
            && ! app()->routesAreCached()
            && (bool) config('wedding-reset.testing_only', false)
            && app()->environment('testing');
    }

    /**
     * Resolve the Reset endpoint for the UI capability, or null.
     *
     * UI-facing approximation only: the page middleware (verified + active
     * account) and `{wedding}` implicit binding (soft-deleted rows do not
     * resolve) pre-filter ineligible actors; the server independently
     * re-checks authorization, eligibility, confirmation, and the epoch on
     * every POST. A same-request TOCTOU (account deactivated between
     * middleware and render) can only flash the control to someone the
     * POST itself would reject.
     *
     * The route must additionally exist (it is only registered under the
     * gate), so a mismatched state fails closed instead of crashing.
     */
    public static function target(Wedding $wedding, ?string $membershipRole): ?string
    {
        if (! self::enabled()) {
            return null;
        }

        if ($membershipRole !== 'owner'
            || $wedding->onboarding_status !== 'completed'
            || $wedding->status === 'Cancelled') {
            return null;
        }

        if (! Route::has('weddings.reset.store')) {
            return null;
        }

        return route('weddings.reset.store', $wedding);
    }
}
