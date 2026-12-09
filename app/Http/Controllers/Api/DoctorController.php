<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleName;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\DoctorResource;
use App\Models\DoctorProfile;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DoctorController extends Controller
{
    public function index(Request $request)
    {
        $isStaff = auth('api')->user()->can('doctor.update');

        $doctors = DoctorProfile::with(['user', 'specialties'])
            ->when(! $isStaff, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('is_active', true)))
            ->when($request->filled('specialty_id'), fn ($q) => $q->whereHas(
                'specialties', fn ($s) => $s->where('specialties.id', $request->specialty_id)
            ))
            ->when($request->filled('search'), fn ($q) => $q->whereHas(
                'user', fn ($u) => $u->where('name', 'like', '%' . $request->search . '%')
            ))
            ->get();

        return ApiResponse::success(DoctorResource::collection($doctors)->resolve());
    }

    public function show(DoctorProfile $doctor)
    {
        return ApiResponse::success($this->format($doctor));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'            => 'required|string|max:255',
            'phone'           => 'required|string|max:20|unique:users,phone',
            'email'           => 'nullable|email|max:255|unique:users,email',
            'password'        => 'required|string|min:8',
            'bio'             => 'nullable|string',
            'slot_duration'   => 'required|integer|min:5|max:240',
            'specialty_ids'   => 'required|array|min:1',
            'specialty_ids.*' => 'exists:specialties,id',
        ]);

        $doctor = DB::transaction(function () use ($data) {
            $user = User::create([
                'name'      => $data['name'],
                'phone'     => $data['phone'],
                'email'     => $data['email'] ?? null,
                'password'  => $data['password'],
                'is_active' => true,
            ]);

            $user->syncRoles([RoleName::Doctor->value]);

            $doctor = DoctorProfile::create([
                'user_id'       => $user->id,
                'bio'           => $data['bio'] ?? null,
                'slot_duration' => $data['slot_duration'],
            ]);

            $doctor->specialties()->sync($data['specialty_ids']);

            return $doctor;
        });

        return ApiResponse::success($this->format($doctor), 'Doctor created successfully', 201);
    }

    public function update(Request $request, DoctorProfile $doctor)
    {
        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'phone'         => 'required|string|max:20|unique:users,phone,' . $doctor->user_id,
            'email'         => 'nullable|email|max:255|unique:users,email,' . $doctor->user_id,
            'bio'           => 'nullable|string',
            // Changing it affects only future generated slots, not existing appointments
            'slot_duration' => 'required|integer|min:5|max:240',
            'is_active'     => 'sometimes|boolean',
        ]);

        DB::transaction(function () use ($doctor, $data) {
            $doctor->user->update([
                'name'      => $data['name'],
                'phone'     => $data['phone'],
                'email'     => $data['email'] ?? null,
                'is_active' => $data['is_active'] ?? $doctor->user->is_active,
            ]);

            $doctor->update([
                'bio'           => $data['bio'] ?? null,
                'slot_duration' => $data['slot_duration'],
            ]);
        });

        return ApiResponse::success($this->format($doctor), 'Doctor updated successfully');
    }

    public function assignSpecialties(Request $request, DoctorProfile $doctor)
    {
        $data = $request->validate([
            'specialty_ids'   => 'required|array|min:1',
            'specialty_ids.*' => 'exists:specialties,id',
        ]);

        $doctor->specialties()->sync($data['specialty_ids']);

        return ApiResponse::success($this->format($doctor), 'Specialties updated successfully');
    }

    public function destroy(DoctorProfile $doctor)
    {
        if ($doctor->appointments()->exists()) {
            throw new BusinessRuleException(
                'Cannot delete a doctor that has appointments. Deactivate the account instead',
                409
            );
        }

        $doctor->user->delete(); // the profile and schedules are removed by cascade

        return ApiResponse::success(null, 'Doctor deleted successfully');
    }

    private function format(DoctorProfile $doctor): array
    {
        return (new DoctorResource($doctor->fresh(['user', 'specialties'])))->resolve();
    }
}