<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DoctorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $canSeeContact = auth('api')->user()?->can('doctor.update') ?? false;

        return [
            'id'            => $this->id,
            'name'          => $this->user->name,
            'bio'           => $this->bio,
            'slot_duration' => $this->slot_duration,
            'is_active'     => (bool) $this->user->is_active,
            'specialties'   => $this->specialties->map(fn ($s) => [
                'id'   => $s->id,
                'name' => $s->name,
            ])->values(),

            $this->mergeWhen($canSeeContact, [
                'user_id' => $this->user_id,
                'phone'   => $this->user->phone,
                'email'   => $this->user->email,
            ]),
        ];
    }
}