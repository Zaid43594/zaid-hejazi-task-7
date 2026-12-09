<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientProfile extends Model
{
    protected $fillable = [
        'user_id',
        'date_of_birth',
        'gender',
        'notes',
        'is_restricted',
        'restricted_until'
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'is_restricted' => 'boolean',
        'restricted_until' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function isCurrentlyRestricted(): bool
    {
        return $this->is_restricted
            && ($this->restricted_until === null || $this->restricted_until->isFuture());
    }
}
