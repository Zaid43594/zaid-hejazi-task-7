<?php

namespace App\Enums;

use App\Models\User;

enum AppointmentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Arrived = 'arrived';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::NoShow]);
    }


    public static function active(): array
    {
        return [self::Pending, self::Confirmed, self::Arrived, self::Completed];
    }

    public static function activeValues(): array
    {
        return array_map(fn(self $s) => $s->value, self::active());
    }

    /** Manager: any record. Doctor: his own appointments. Patient: his own COMPLETED appointments. */
    public function viewMedicalRecord(User $user, Appointment $appointment): bool
    {
        if ($user->can('medicalRecord.viewAll')) {
            return true;
        }

        if (! $user->can('medicalRecord.viewOwn')) {
            return false;
        }

        if ($appointment->doctor->user_id === $user->id) {
            return true;
        }

        return $appointment->patient->user_id === $user->id
            && $appointment->status === AppointmentStatus::Completed;
    }

    /** Only the doctor assigned to the appointment. */
    public function writeMedicalRecord(User $user, Appointment $appointment): bool
    {
        return $user->can('medicalRecord.write')
            && $appointment->doctor->user_id === $user->id;
    }

    /** Only the doctor assigned to the appointment. */
    public function complete(User $user, Appointment $appointment): bool
    {
        return $user->can('appointment.complete')
            && $appointment->doctor->user_id === $user->id;
    }
}
