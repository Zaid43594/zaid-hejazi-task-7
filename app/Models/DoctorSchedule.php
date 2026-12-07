<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctorSchedule extends Model
{

    protected $fillable = ['doctor_profile_id', 'day_of_week', 'start_time', 'end_time', 'is_active'];
    
    protected $casts = ['is_active' => 'boolean'];

    public function doctor()
    {
        return $this->belongsTo(DoctorProfile::class, 'doctor_profile_id');
    }
}
