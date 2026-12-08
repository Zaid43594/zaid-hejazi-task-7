<?php

namespace Database\Seeders\RBAC;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SuperAdmin extends Seeder
{
    public function run(): void
    {
        $role = Role::firstOrCreate([
            'name'       => RoleName::SuperAdmin->value,
            'guard_name' => 'api',
        ]);

        // All permissions except those exclusive to the doctor (per the requirements table)
        $permissions = Permission::where('guard_name', 'api')
            ->whereNotIn('name', ['medicalRecord.write', 'appointment.complete'])
            ->get();

        $role->syncPermissions($permissions);

        $admin = User::firstOrCreate(
            ['phone' => '0500000001'],
            [
                'name'      => 'Main Admin',
                'email'     => 'admin@clinic.test',
                'password'  => 'ChangeMe@12345',  
                'is_active' => true,
            ]
        );

        $admin->assignRole($role);
    }
}