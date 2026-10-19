<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;
use App\Models\Wedding;

class AppointmentPolicy
{
    public function __construct(private WeddingPolicy $weddingPolicy) {}

    public function viewAny(User $user, Wedding $wedding): bool
    {
        return $this->weddingPolicy->view($user, $wedding);
    }

    public function create(User $user, Wedding $wedding): bool
    {
        return $this->weddingPolicy->update($user, $wedding);
    }

    public function view(User $user, Appointment $appointment): bool
    {
        $wedding = Appointment::query()->find($appointment->id)?->wedding()->first();

        return $wedding !== null && $this->weddingPolicy->view($user, $wedding);
    }

    public function update(User $user, Appointment $appointment): bool
    {
        $wedding = Appointment::query()->find($appointment->id)?->wedding()->first();

        return $wedding !== null && $this->weddingPolicy->update($user, $wedding);
    }

    public function cancel(User $user, Appointment $appointment): bool
    {
        return $this->update($user, $appointment);
    }

    public function delete(User $user, Appointment $appointment): bool
    {
        return $this->update($user, $appointment);
    }
}
