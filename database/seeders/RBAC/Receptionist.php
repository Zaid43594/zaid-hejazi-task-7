<?php

namespace Database\Seeders\RBAC;

use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class Receptionist extends Seeder
{
    public function run(): void
    {
        $role = Role::firstOrCreate([
            'name'       => RoleName::Receptionist->value,
            'guard_name' => 'api',
        ]);

        $role->syncPermissions([
            'specialty.viewAll',
            'doctor.viewAll',
            'slot.view',
            'patient.create',
            'appointment.bookForPatient',
            'appointment.viewAll',
            'appointment.confirm',
            'appointment.cancelAny',
            'appointment.markArrived',
            'appointment.markNoShow',
        ]);
    }
}