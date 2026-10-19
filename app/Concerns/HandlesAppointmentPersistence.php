<?php

namespace App\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

trait HandlesAppointmentPersistence
{
    /** @template T
     * @param  Closure(): T  $operation
     * @return T
     */
    protected function persistAppointment(Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (AuthorizationException|ModelNotFoundException|ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            report(new RuntimeException('Appointment persistence failed and was rolled back.'));
            throw ValidationException::withMessages(['appointment' => __('Appointment changes could not be completed safely. No changes were saved.')]);
        }
    }
}
