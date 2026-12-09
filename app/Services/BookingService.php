<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\PatientProfile;
use App\Models\Specialty;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    /** Max days ahead for patient self-booking (reception and manager are not limited). */
    public const MAX_BOOKING_DAYS = 60;

    public function __construct(private SlotService $slots)
    {
    }

    public function book(User $actor, array $data): Appointment
    {
        $byStaff = $actor->can('appointment.bookForPatient');

        // 1) Who is the patient?
        if ($byStaff) {
            if (empty($data['patient_id'])) {
                throw ValidationException::withMessages([
                    'patient_id' => ['The patient_id field is required when booking on behalf of a patient.'],
                ]);
            }
            $patient = PatientProfile::findOrFail($data['patient_id']);
        } else {
            $patient = $actor->patientProfile;

            if (! $patient) {
                throw new BusinessRuleException('Only patients can book for themselves', 403);
            }

            // Restricted patients cannot self-book
            if ($patient->isCurrentlyRestricted()) {
                throw new BusinessRuleException(
                    'Your account is temporarily restricted. Please book through the reception or administration',
                    403
                );
            }
        }

        $date    = Carbon::createFromFormat('Y-m-d', $data['appointment_date'])->startOfDay();
        $startAt = Carbon::parse($date->toDateString() . ' ' . $data['start_time']);

        // 2) Booking horizon (self-booking only)
        if (! $byStaff && $date->gt(today()->addDays(self::MAX_BOOKING_DAYS))) {
            throw new BusinessRuleException(
                'Self-booking is limited to ' . self::MAX_BOOKING_DAYS . ' days ahead. Please contact the reception',
                422
            );
        }

        // 3) Past date / time
        if ($startAt->lte(now())) {
            throw new BusinessRuleException('Booking for a past date or time is not permitted', 422);
        }

        // 4) Doctor / specialty alignment
        $doctor    = DoctorProfile::with('user')->findOrFail($data['doctor_id']);
        $specialty = Specialty::findOrFail($data['specialty_id']);

        if (! $doctor->user->is_active || ! $specialty->is_active) {
            throw new BusinessRuleException('The selected doctor or specialty is not available', 422);
        }

        if (! $doctor->specialties()->whereKey($specialty->id)->exists()) {
            throw new BusinessRuleException('The selected doctor is not associated with the chosen specialty', 422);
        }

        // 5) Doctor schedule and consultation duration
        if (! in_array($data['start_time'], $this->slots->gridStarts($doctor, $date), true)) {
            throw new BusinessRuleException(
                'The requested time is outside the doctor\'s working hours or does not match the consultation duration',
                422
            );
        }

        // The server decides the end time; the client never sends it
        $startTime = $startAt->format('H:i:s');
        $endTime   = $startAt->copy()->addMinutes($doctor->slot_duration)->format('H:i:s');
        $day       = $date->toDateString();

        // 6) Conflict checks under lock
        try {
            return DB::transaction(function () use ($actor, $byStaff, $doctor, $patient, $specialty, $day, $startTime, $endTime) {

                // Always lock in the same order (doctor, then patient) to avoid deadlocks.
                // Concurrent bookings for this doctor / patient queue here.
                DoctorProfile::whereKey($doctor->id)->lockForUpdate()->first();
                PatientProfile::whereKey($patient->id)->lockForUpdate()->first();

                $doctorBusy = Appointment::where('doctor_profile_id', $doctor->id)
                    ->whereDate('appointment_date', $day)
                    ->whereIn('status', AppointmentStatus::activeValues())
                    ->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime)
                    ->exists();

                if ($doctorBusy) {
                    throw new BusinessRuleException('The requested time has just been booked', 409);
                }

                $patientBusy = Appointment::where('patient_profile_id', $patient->id)
                    ->whereDate('appointment_date', $day)
                    ->whereIn('status', AppointmentStatus::activeValues())
                    ->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime)
                    ->exists();

                if ($patientBusy) {
                    throw new BusinessRuleException('The patient already has another appointment at that time', 409);
                }

                return Appointment::create([
                    'patient_profile_id' => $patient->id,
                    'doctor_profile_id'  => $doctor->id,
                    'specialty_id'       => $specialty->id,
                    'appointment_date'   => $day,
                    'start_time'         => $startTime,
                    'end_time'           => $endTime,
                    // Staff bookings are confirmed immediately; patient bookings wait for confirmation
                    'status'             => $byStaff ? AppointmentStatus::Confirmed : AppointmentStatus::Pending,
                    'booked_by'          => $actor->id,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // Last line of defense: the unique index on (doctor, date, active start)
            throw new BusinessRuleException('The requested time has just been booked', 409);
        }
    }

    public function cancel(User $actor, Appointment $appointment, ?string $reason): Appointment
    {
        return DB::transaction(function () use ($actor, $appointment, $reason) {

            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($appointment->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
                throw new BusinessRuleException('Only pending or confirmed appointments can be cancelled', 422);
            }

            // The 6-hour rule applies to patients; reception and manager can cancel anytime
            if (! $actor->can('appointment.cancelAny')) {
                $startAt = Carbon::parse($appointment->appointment_date->toDateString() . ' ' . $appointment->start_time);

                if ($startAt->lt(now()->addHours(6))) {
                    throw new BusinessRuleException(
                        'Appointments can only be cancelled at least 6 hours in advance. Please contact the reception desk',
                        422
                    );
                }
            }

            $appointment->update([
                'status'              => AppointmentStatus::Cancelled,
                'cancelled_by'        => $actor->id,
                'cancellation_reason' => $reason,
            ]);

            return $appointment;
        });
    }
}