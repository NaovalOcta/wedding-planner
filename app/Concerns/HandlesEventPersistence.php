<?php

namespace App\Concerns;

use App\Actions\Weddings\StaleWeddingCycle;
use App\Exceptions\EventConflict;
use App\Exceptions\EventWarningConfirmationRequired;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Throwable;

trait HandlesEventPersistence
{
    /** @param Closure(): RedirectResponse $operation */
    protected function persistEvent(Closure $operation): RedirectResponse
    {
        try {
            return $operation();
        } catch (EventWarningConfirmationRequired $confirmation) {
            Inertia::flash('event_confirmation', ['required' => true, 'warnings' => $confirmation->warnings, 'fingerprint' => $confirmation->fingerprint]);

            return back()->withInput();
        } catch (AuthorizationException|ModelNotFoundException|ValidationException|EventConflict|StaleWeddingCycle $exception) {
            throw $exception;
        } catch (Throwable) {
            report(new RuntimeException('Event persistence failed and was rolled back.'));
            throw ValidationException::withMessages(['event' => __('Event changes could not be completed safely. No changes were saved.')]);
        }
    }
}
