<?php

namespace Database\Seeders\RBAC;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            // Roles
            'role.viewAll',
            'role.view',
            'role.create',
            'role.update',
            'role.delete',
            'role.assignPermission',
            'role.removePermission',
            'role.viewPermissions',
            'role.assignUser',
            'permissions.viewAll',

            // Specialties
            'specialty.viewAll',
            'specialty.create',
            'specialty.update',
            'specialty.delete',

            // Doctors
            'doctor.viewAll',
            'doctor.create',
            'doctor.update',
            'doctor.delete',
            'doctor.assignSpecialty',

            // Doctor schedules
            'schedule.viewAll',
            'schedule.create',
            'schedule.update',
            'schedule.delete',

            // Slots
            'slot.view',

            // Patients
            'patient.create',
            'patient.removeRestriction',

            // Appointments
            'appointment.book',
            'appointment.bookForPatient',
            'appointment.viewAll',
            'appointment.viewOwn',
            'appointment.confirm',
            'appointment.cancel',
            'appointment.cancelAny',
            'appointment.markArrived',
            'appointment.markNoShow',
            'appointment.complete',

            // Medical records
            'medicalRecord.viewAll',
            'medicalRecord.viewOwn',
            'medicalRecord.write',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name'       => $permission,
                'guard_name' => 'api',
            ]);
        }
    }
}
