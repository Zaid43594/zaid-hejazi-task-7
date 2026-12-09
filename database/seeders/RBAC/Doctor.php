<?php

namespace Database\Seeders\RBAC;

use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class Doctor extends Seeder
{
    public function run(): void
    {
        $role = Role::firstOrCreate([
            'name'       => RoleName::Doctor->value,
            'guard_name' => 'api',
        ]);

        $role->syncPermissions([
            'specialty.viewAll',
            'doctor.viewAll',
            'slot.view',
            'appointment.viewOwn',
            'appointment.complete',
            'medicalRecord.viewOwn',
            'medicalRecord.write',
        ]);
    }
}