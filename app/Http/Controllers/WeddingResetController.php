<?php

namespace App\Http\Controllers;

use App\Actions\Weddings\ResetWedding;
use App\Http\Requests\Weddings\ResetWeddingRequest;
use App\Models\Wedding;
use App\Support\WeddingResetTestingGate;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Preparatory Reset controller. The operational route for this action is
 * deliberately not registered in routes/web.php; the Wedding Reset control
 * stays closed until the release gate is approved. Tests exercise this
 * contract through isolated route registration only.
 */
class WeddingResetController extends Controller
{
    public function store(ResetWeddingRequest $request, Wedding $wedding, ResetWedding $resetWedding): RedirectResponse
    {
        // Cached route registration is not request-time authorization to expose
        // this testing-only endpoint, including caches from earlier builds.
        abort_unless(WeddingResetTestingGate::enabled(), 404);

        $result = $resetWedding->handle($request->user(), $wedding, $request->string('expected_cycle')->toString());

        if ($result['outcome'] === 'replay') {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('This Wedding already requires onboarding. No changes were made.')]);

            return to_route('weddings.onboarding.edit', $wedding);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Wedding reset complete. Complete onboarding to begin the new cycle.')]);

        return to_route('weddings.onboarding.edit', $wedding);
    }
}
