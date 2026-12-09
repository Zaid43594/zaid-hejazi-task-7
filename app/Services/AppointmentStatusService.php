<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Appointment;
use App\Models\PatientProfile;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AppointmentStatusService
{
    public const NO_SHOW_LIMIT       = 2;  // no-shows that trigger a restriction
    public const NO_SHOW_WINDOW_DAYS = 60; // ... within this many days
    public const RESTRICTION_WEEKS   = 2;

    public function confirm(Appointment $appointment): Appointment
    {
        return DB::transaction(function () use ($appointment) {
            $appointment = $this->lock($appointment);

            $this->ensureCanMove($appointment, [AppointmentStatus::Pending], AppointmentStatus::Confirmed);

            $appointment->update(['status' => AppointmentStatus::Confirmed]);

            return $appointment;
        });
    }

    public function markArrived(Appointment $appointment): Appointment
    {
        return DB::transaction(function () use ($appointment) {
            $appointment = $this->lock($appointment);

            $this->ensureCanMove(
                $appointment,
                [AppointmentStatus::Pending, AppointmentStatus::Confirmed],
                AppointmentStatus::Arrived
            );

            if (! $appointment->appointment_date->isToday()) {
                throw new BusinessRuleException('Arrival can only be recorded on the day of the appointment', 422);
            }

            $appointment->update(['status' => AppointmentStatus::Arrived]);

            return $appointment;
        });
    }

    /** @return array{appointment: Appointment, patient_restricted: bool} */
    public function markNoShow(Appointment $appointment): array
    {
        return DB::transaction(function () use ($appointment) {
            $appointment = $this->lock($appointment);

            $this->ensureCanMove(
                $appointment,
                [AppointmentStatus::Pending, AppointmentStatus::Confirmed],
                AppointmentStatus::NoShow
            );

            $startAt = Carbon::parse($appointment->appointment_date->toDateString() . ' ' . $appointment->start_time);

            if ($startAt->isFuture()) {
                throw new BusinessRuleException('An appointment can be marked as no-show only after its start time', 422);
            }

            // Serialize no-show counting per patient so two simultaneous no-shows are both counted
            $patient = PatientProfile::whereKey($appointment->patient_profile_id)->lockForUpdate()->firstOrFail();

            $appointment->update(['status' => AppointmentStatus::NoShow]);

            $count = Appointment::where('patient_profile_id', $patient->id)
                ->where('status', AppointmentStatus::NoShow->value)
                ->whereDate('appointment_date', '>=', today()->subDays(self::NO_SHOW_WINDOW_DAYS)->toDateString())
                ->count();

            $restricted = $count >= self::NO_SHOW_LIMIT;

            if ($restricted) {
                $patient->update([
                    'is_restricted'    => true,
                    'restricted_until' => now()->addWeeks(self::RESTRICTION_WEEKS),
                ]);
            }

            return ['appointment' => $appointment, 'patient_restricted' => $restricted];
        });
    }

    public function complete(Appointment $appointment): Appointment
    {
        return DB::transaction(function () use ($appointment) {
            $appointment = $this->lock($appointment);

            $this->ensureCanMove($appointment, [AppointmentStatus::Arrived], AppointmentStatus::Completed);

            if (! $appointment->medicalRecord()->exists()) {
                throw new BusinessRuleException(
                    'The medical record must be documented before completing the appointment',
                    422
                );
            }

            $appointment->update(['status' => AppointmentStatus::Completed]);

            return $appointment;
        });
    }

    private function lock(Appointment $appointment): Appointment
    {
        return Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
    }

    /** Final statuses (completed, cancelled, no_show) are never in any "allowed from" list. */
    private function ensureCanMove(Appointment $appointment, array $allowedFrom, AppointmentStatus $to): void
    {
        if (! in_array($appointment->status, $allowedFrom, true)) {
            throw new BusinessRuleException(
                "An appointment with status \"{$appointment->status->value}\" cannot be changed to \"{$to->value}\"",
                422
            );
        }
    }
}