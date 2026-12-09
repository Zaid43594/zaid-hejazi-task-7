<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\DoctorProfile;
use Carbon\Carbon;

class SlotService
{
    /**
     * Every slot start time (H:i) generated from the doctor's active shifts
     * for that weekday, ignoring bookings.
     */
    public function gridStarts(DoctorProfile $doctor, Carbon $date): array
    {
        $step   = $doctor->slot_duration;
        $day    = $date->toDateString();
        $starts = [];

        $shifts = $doctor->schedules()
            ->where('is_active', true)
            ->where('day_of_week', $date->dayOfWeek) // 0 = Sunday ... 6 = Saturday
            ->orderBy('start_time')
            ->get();

        foreach ($shifts as $shift) {
            $cursor   = Carbon::parse("$day {$shift->start_time}");
            $shiftEnd = Carbon::parse("$day {$shift->end_time}");

            // Each shift is split separately; a slot must fit completely inside the shift
            while ($cursor->copy()->addMinutes($step)->lte($shiftEnd)) {
                $starts[] = $cursor->format('H:i');
                $cursor->addMinutes($step);
            }
        }

        return $starts;
    }

    /** Grid minus booked and past slots. Cancelled / no-show appointments free their slot. */
    public function availableSlots(DoctorProfile $doctor, Carbon $date): array
    {
        if (! $doctor->user->is_active) {
            return [];
        }

        $day  = $date->toDateString();
        $step = $doctor->slot_duration;
        $now  = now();

        $booked = $doctor->appointments()
            ->whereDate('appointment_date', $day)
            ->whereIn('status', AppointmentStatus::activeValues())
            ->get(['start_time', 'end_time']);

        $slots = [];

        foreach ($this->gridStarts($doctor, $date) as $start) {
            $startAt = Carbon::parse("$day $start");
            $endAt   = $startAt->copy()->addMinutes($step);

            if ($startAt->lte($now)) {
                continue;
            }

            // Overlap test, so appointments created before a slot_duration change still block
            $taken = $booked->contains(fn ($a) =>
                $a->start_time < $endAt->format('H:i:s') && $a->end_time > $startAt->format('H:i:s')
            );

            if (! $taken) {
                $slots[] = ['start_time' => $start, 'end_time' => $endAt->format('H:i')];
            }
        }

        return $slots;
    }
}