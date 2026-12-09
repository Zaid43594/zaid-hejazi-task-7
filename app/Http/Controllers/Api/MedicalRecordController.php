<?php

namespace App\Http\Controllers\Api;

use App\Enums\AppointmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use Illuminate\Support\Facades\Gate;

class MedicalRecordController extends Controller
{
    public function show(Appointment $appointment)
    {
        Gate::forUser(auth('api')->user())->authorize('viewMedicalRecord', $appointment);

        $record = $appointment->medicalRecord;

        if (! $record) {
            throw new BusinessRuleException('No medical record has been documented for this appointment yet', 404);
        }

        return ApiResponse::success($this->format($record));
    }

    /** Create or update the record of an appointment (one record per appointment). */
    public function upsert(Request $request, Appointment $appointment)
    {
        // 403 (ownership) comes before validation and business rules
        Gate::forUser(auth('api')->user())->authorize('writeMedicalRecord', $appointment);

        $data = $request->validate([
            'diagnosis'    => 'required|string',
            'prescription' => 'nullable|string',
            'procedures'   => 'nullable|string',
            'notes'        => 'nullable|string',
        ]);

        $record = DB::transaction(function () use ($appointment, $data) {
            $locked = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [AppointmentStatus::Arrived, AppointmentStatus::Completed], true)) {
                throw new BusinessRuleException(
                    'A medical record can only be written after the patient has arrived',
                    422
                );
            }

            return MedicalRecord::updateOrCreate(['appointment_id' => $locked->id], $data);
        });

        $created = $record->wasRecentlyCreated;

        return ApiResponse::success(
            $this->format($record),
            $created ? 'Medical record created successfully' : 'Medical record updated successfully',
            $created ? 201 : 200
        );
    }

    private function format(MedicalRecord $record): array
    {
        return $record->only([
            'id',
            'appointment_id',
            'diagnosis',
            'prescription',
            'procedures',
            'notes',
            'created_at',
            'updated_at',
        ]);
    }
}
