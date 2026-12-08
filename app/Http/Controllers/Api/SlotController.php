<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Services\SlotService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SlotController extends Controller
{
    public function index(Request $request, DoctorProfile $doctor, SlotService $slots)
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
        ]);

        $date = Carbon::createFromFormat('Y-m-d', $data['date'])->startOfDay();
        $doctor->load('user');

        return ApiResponse::success([
            'doctor_id'     => $doctor->id,
            'doctor_name'   => $doctor->user->name,
            'date'          => $date->toDateString(),
            'slot_duration' => $doctor->slot_duration,
            'slots'         => $slots->availableSlots($doctor, $date),
        ]);
    }
}