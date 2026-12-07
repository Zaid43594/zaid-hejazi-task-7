<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Specialty extends Model
{
    protected $fillable = ['name', 'description', 'is_active'];
    
    protected $casts = ['is_active' => 'boolean'];

    public function doctors()
    {
        return $this->belongsToMany(DoctorProfile::class, 'doctor_specialty');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }
}
