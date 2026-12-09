<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleName;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\PatientProfile;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientController extends Controller
{
    /** Receptionist / manager creates a patient account on their behalf. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'phone'         => 'required|string|max:20|unique:users,phone',
            'email'         => 'nullable|email|max:255|unique:users,email',
            'password'      => 'required|string|min:8',
            'date_of_birth' => 'nullable|date|before:today',
            'gender'        => 'nullable|in:male,female',
        ]);

        $patient = DB::transaction(function () use ($data) {
            $user = User::create([
                'name'      => $data['name'],
                'phone'     => $data['phone'],
                'email'     => $data['email'] ?? null,
                'password'  => $data['password'],
                'is_active' => true,
            ]);

            $user->syncRoles([RoleName::Patient->value]);

            return PatientProfile::create([
                'user_id'       => $user->id,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender'        => $data['gender'] ?? null,
            ]);
        });

        return ApiResponse::success($patient->load('user:id,name,phone,email'), 'Patient created successfully', 201);
    }

    public function removeRestriction(PatientProfile $patient)
    {
        if (! $patient->is_restricted) {
            throw new BusinessRuleException('This patient account is not restricted', 422);
        }

        $patient->update([
            'is_restricted'    => false,
            'restricted_until' => null,
        ]);

        return ApiResponse::success($patient->load('user:id,name,phone'), 'Restriction removed successfully');
    }
}