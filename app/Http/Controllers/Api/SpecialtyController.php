<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Specialty;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class SpecialtyController extends Controller
{
    public function index(Request $request)
    {
        $isStaff = auth('api')->user()->can('specialty.update');

        $specialties = Specialty::query()
            // Patients and receptionists only see active specialties
            ->when(! $isStaff, fn ($q) => $q->where('is_active', true))
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%' . $request->search . '%'))
            ->orderBy('name')
            ->get();

        return ApiResponse::success($specialties);
    }

    public function show(Specialty $specialty)
    {
        return ApiResponse::success($specialty);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:150|unique:specialties,name',
            'description' => 'nullable|string',
            'is_active'   => 'sometimes|boolean',
        ]);

        $specialty = Specialty::create($data);

        return ApiResponse::success($specialty, 'Specialty created successfully', 201);
    }

    public function update(Request $request, Specialty $specialty)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:150|unique:specialties,name,' . $specialty->id,
            'description' => 'nullable|string',
            'is_active'   => 'sometimes|boolean',
        ]);

        $specialty->update($data);

        return ApiResponse::success($specialty, 'Specialty updated successfully');
    }

    public function destroy(Specialty $specialty)
    {
        if ($specialty->appointments()->exists()) {
            throw new BusinessRuleException(
                'Cannot delete a specialty that has appointments. Deactivate it instead',
                409
            );
        }

        $specialty->delete(); // doctor_specialty rows are removed by cascade

        return ApiResponse::success(null, 'Specialty deleted successfully');
    }
}