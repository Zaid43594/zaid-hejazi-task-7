<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Patient phone is for reception / manager only
        $canSeeContact = auth('api')->user()?->can('appointment.viewAll') ?? false;

        return [
            'id'               => $this->id,
            'status'           => $this->status->value,
            'appointment_date' => $this->appointment_date->toDateString(),
            'start_time'       => substr($this->start_time, 0, 5),
            'end_time'         => substr($this->end_time, 0, 5),

            'doctor'    => [
                'id'   => $this->doctor->id,
                'name' => $this->doctor->user->name,
            ],
            'specialty' => [
                'id'   => $this->specialty->id,
                'name' => $this->specialty->name,
            ],
            'patient'   => [
                'id'   => $this->patient->id,
                'name' => $this->patient->user->name,
                $this->mergeWhen($canSeeContact, ['phone' => $this->patient->user->phone]),
            ],

            'booked_by'           => $this->bookedBy?->name,
            'cancelled_by'        => $this->cancelledBy?->name,
            'cancellation_reason' => $this->cancellation_reason,
            'created_at'          => $this->created_at,
        ];
    }
}
