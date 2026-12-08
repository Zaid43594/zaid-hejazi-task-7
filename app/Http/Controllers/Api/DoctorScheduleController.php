<?php

namespace App\Http\Controllers\Api;

use App\Enums\AppointmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\DoctorSchedule;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class DoctorScheduleController extends Controller
{
    public function index(DoctorProfile $doctor)
    {
        $schedules = $doctor->schedules()
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();

        return ApiResponse::success($schedules);
    }

    public function store(Request $request, DoctorProfile $doctor)
    {
        $data = $this->validated($request);

        $this->ensureValidShift($doctor, $data);

        $schedule = $doctor->schedules()->create($data);

        return ApiResponse::success($schedule, 'Schedule created successfully', 201);
    }

    public function update(Request $request, DoctorSchedule $schedule)
    {
        $doctor = $schedule->doctor;
        $data   = $this->validated($request);

        $this->ensureValidShift($doctor, $data, $schedule->id);

        $schedule->update($data);

        return $this->respondWithWarning($doctor, $schedule->fresh(), 'Schedule updated successfully');
    }

    public function destroy(DoctorSchedule $schedule)
    {
        $doctor = $schedule->doctor;

        $schedule->delete();

        return $this->respondWithWarning($doctor, null, 'Schedule deleted successfully');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'day_of_week' => 'required|integer|between:0,6', // 0 = Sunday ... 6 = Saturday
            'start_time'  => 'required|date_format:H:i',
            'end_time'    => 'required|date_format:H:i|after:start_time',
            'is_active'   => 'sometimes|boolean',
        ]);
    }

    private function ensureValidShift(DoctorProfile $doctor, array $data, ?int $ignoreId = null): void
    {
        // The shift must fit at least one consultation
        $minutes = (strtotime($data['end_time']) - strtotime($data['start_time'])) / 60;

        if ($minutes < $doctor->slot_duration) {
            throw new BusinessRuleException(
                "The shift is shorter than the consultation duration ({$doctor->slot_duration} minutes)",
                422
            );
        }

        // Same-day shifts must not overlap
        if (($data['is_active'] ?? true) === false) {
            return;
        }

        $overlaps = $doctor->schedules()
            ->where('day_of_week', $data['day_of_week'])
            ->where('is_active', true)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->exists();

        if ($overlaps) {
            throw new BusinessRuleException('This shift overlaps with an existing shift on the same day', 422);
        }
    }

    private function respondWithWarning(DoctorProfile $doctor, ?DoctorSchedule $schedule, string $message)
    {
        $affected = $this->affectedAppointmentIds($doctor);

        if ($affected) {
            $message .= '. Some booked appointments are now outside the working hours and need rescheduling';
        }

        return ApiResponse::success([
            'schedule'                 => $schedule,
            'affected_appointment_ids' => $affected,
        ], $message);
    }

    /** Future pending/confirmed appointments that no longer fall inside an active shift. */
    private function affectedAppointmentIds(DoctorProfile $doctor): array
    {
        $shifts = $doctor->schedules()->where('is_active', true)->get()->groupBy('day_of_week');

        return $doctor->appointments()
            ->whereDate('appointment_date', '>=', today())
            ->whereIn('status', [AppointmentStatus::Pending->value, AppointmentStatus::Confirmed->value])
            ->get()
            ->filter(function ($appointment) use ($shifts) {
                $dayShifts = $shifts->get($appointment->appointment_date->dayOfWeek, collect());

                return ! $dayShifts->contains(fn ($s) =>
                    $appointment->start_time >= $s->start_time && $appointment->end_time <= $s->end_time
                );
            })
            ->pluck('id')
            ->values()
            ->all();
    }
}