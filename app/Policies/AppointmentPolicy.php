<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): bool
    {
        if ($user->can('appointment.viewAll')) {
            return true;
        }

        return $user->can('appointment.viewOwn') && $this->isOwner($user, $appointment);
    }

    public function cancel(User $user, Appointment $appointment): bool
    {
        if ($user->can('appointment.cancelAny')) {
            return true;
        }

        // A patient can only cancel his own appointment
        return $user->can('appointment.cancel') && $appointment->patient->user_id === $user->id;
    }

    private function isOwner(User $user, Appointment $appointment): bool
    {
        return $appointment->doctor->user_id === $user->id
            || $appointment->patient->user_id === $user->id;
    }
}
