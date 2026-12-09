<?php

namespace App\Http\Controllers\Api;

use App\Enums\AppointmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Services\AppointmentStatusService;
use App\Services\BookingService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    private const RELATIONS = ['doctor.user', 'specialty', 'patient.user', 'bookedBy', 'cancelledBy'];

    public function index(Request $request)
    {
        $user = auth('api')->user();

        $request->validate([
            'status'     => ['sometimes', Rule::enum(AppointmentStatus::class)],
            'period'     => 'sometimes|in:upcoming,past',
            'date'       => 'sometimes|date_format:Y-m-d',
            'date_from'  => 'sometimes|date_format:Y-m-d',
            'date_to'    => 'sometimes|date_format:Y-m-d',
            'doctor_id'  => 'sometimes|integer',
            'patient_id' => 'sometimes|integer',
            'per_page'   => 'sometimes|integer|between:1,100',
        ]);

        $query = Appointment::with(self::RELATIONS);

        // Scope by role: reception / manager see all, doctor and patient see only their own
        if ($user->can('appointment.viewAll')) {
            $query->when($request->filled('doctor_id'), fn($q) => $q->where('doctor_profile_id', $request->input('doctor_id')))
                ->when($request->filled('patient_id'), fn($q) => $q->where('patient_profile_id', $request->input('patient_id')));
        } elseif ($user->doctorProfile) {
            $query->where('doctor_profile_id', $user->doctorProfile->id);
        } elseif ($user->patientProfile) {
            $query->where('patient_profile_id', $user->patientProfile->id);
        } else {
            $query->whereRaw('1 = 0');
        }

        $period = $request->input('period');

        $query->when($request->filled('status'), fn($q) => $q->where('status', $request->input('status')))
            ->when($period === 'upcoming', fn($q) => $q->whereDate('appointment_date', '>=', today()))
            ->when($period === 'past', fn($q) => $q->whereDate('appointment_date', '<', today()))
            ->when($request->filled('date'), fn($q) => $q->whereDate('appointment_date', $request->input('date')))
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('appointment_date', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('appointment_date', '<=', $request->input('date_to')));

        $direction = $period === 'past' ? 'desc' : 'asc';

        $paginator = $query->orderBy('appointment_date', $direction)
            ->orderBy('start_time', $direction)
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success([
            'items'      => $paginator->getCollection()
                ->map(fn($a) => (new AppointmentResource($a))->resolve())
                ->values(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function show(Appointment $appointment)
    {
        Gate::forUser(auth('api')->user())->authorize('view', $appointment);

        return ApiResponse::success($this->format($appointment));
    }

    public function store(Request $request, BookingService $booking)
    {
        $data = $request->validate([
            'doctor_id'        => 'required|exists:doctor_profiles,id',
            'specialty_id'     => 'required|exists:specialties,id',
            'appointment_date' => 'required|date_format:Y-m-d',
            'start_time'       => 'required|date_format:H:i',
            'patient_id'       => 'nullable|exists:patient_profiles,id', // used by reception / manager only
        ]);

        $appointment = $booking->book(auth('api')->user(), $data);

        return ApiResponse::success($this->format($appointment), 'Appointment booked successfully', 201);
    }

    public function cancel(Request $request, Appointment $appointment, BookingService $booking)
    {
        $user = auth('api')->user();

        // 403 (ownership) comes before the business rules (422)
        Gate::forUser($user)->authorize('cancel', $appointment);

        $data = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $appointment = $booking->cancel($user, $appointment, $data['reason'] ?? null);

        return ApiResponse::success($this->format($appointment), 'Appointment cancelled successfully');
    }

    private function format(Appointment $appointment): array
    {
        return (new AppointmentResource($appointment->load(self::RELATIONS)))->resolve();
    }

    public function confirm(Appointment $appointment, AppointmentStatusService $status)
    {
        return ApiResponse::success(
            $this->format($status->confirm($appointment)),
            'Appointment confirmed successfully'
        );
    }

    public function arrive(Appointment $appointment, AppointmentStatusService $status)
    {
        return ApiResponse::success(
            $this->format($status->markArrived($appointment)),
            'Patient arrival recorded successfully'
        );
    }

    public function noShow(Appointment $appointment, AppointmentStatusService $status)
    {
        $result = $status->markNoShow($appointment);

        return ApiResponse::success([
            'appointment'        => $this->format($result['appointment']),
            'patient_restricted' => $result['patient_restricted'],
        ], $result['patient_restricted']
            ? 'Appointment marked as no-show. The patient account has been restricted for two weeks'
            : 'Appointment marked as no-show');
    }

    public function complete(Appointment $appointment, AppointmentStatusService $status)
    {
        Gate::forUser(auth('api')->user())->authorize('complete', $appointment);

        return ApiResponse::success(
            $this->format($status->complete($appointment)),
            'Appointment completed successfully'
        );
    }

    /** A doctor's schedule for one day (default today). A doctor can only see his own. */
    public function forDoctor(Request $request, DoctorProfile $doctor)
    {
        $user = auth('api')->user();

        if (! $user->can('appointment.viewAll') && $user->doctorProfile?->id !== $doctor->id) {
            throw new BusinessRuleException('You can only view your own appointments', 403);
        }

        $data = $request->validate([
            'date' => 'sometimes|date_format:Y-m-d',
        ]);

        $date = $data['date'] ?? today()->toDateString();

        $appointments = Appointment::with(self::RELATIONS)
            ->where('doctor_profile_id', $doctor->id)
            ->whereDate('appointment_date', $date)
            ->orderBy('start_time')
            ->get();

        return ApiResponse::success([
            'doctor_id'    => $doctor->id,
            'date'         => $date,
            'appointments' => $appointments->map(fn($a) => (new AppointmentResource($a))->resolve())->values(),
        ]);
    }
}
