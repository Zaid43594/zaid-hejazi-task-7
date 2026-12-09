<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\DoctorProfile;
use App\Models\DoctorSchedule;
use App\Models\PatientProfile;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // Specialties
        $specialties = collect(['Orthodontics', 'Dental Implants', 'Oral Surgery', 'Pediatric Dentistry'])
            ->mapWithKeys(fn($name) => [
                $name => Specialty::firstOrCreate(['name' => $name], ['is_active' => true]),
            ]);

        // Doctors: [name, phone, slot duration (minutes), specialties]
        $doctors = [
            ['Dr. Ahmed Khalid', '0500000101', 30, ['Orthodontics', 'Dental Implants']],
            ['Dr. Sara Alali',   '0500000102', 45, ['Pediatric Dentistry']],
            ['Dr. Khalid Alnemr', '0500000103', 30, ['Oral Surgery']],
        ];

        foreach ($doctors as [$name, $phone, $slot, $specs]) {
            $user = User::firstOrCreate(
                ['phone' => $phone],
                ['name' => $name, 'password' => 'Password@123', 'is_active' => true]
            );
            $user->syncRoles([RoleName::Doctor->value]);

            $profile = DoctorProfile::firstOrCreate(
                ['user_id' => $user->id],
                ['slot_duration' => $slot, 'bio' => 'Experienced dentist.']
            );

            $profile->specialties()->sync(
                collect($specs)->map(fn($s) => $specialties[$s]->id)->all()
            );

            // Sunday (0) and Tuesday (2), 10:00 to 16:00
            foreach ([0, 2] as $day) {
                DoctorSchedule::firstOrCreate(
                    ['doctor_profile_id' => $profile->id, 'day_of_week' => $day, 'start_time' => '10:00'],
                    ['end_time' => '16:00', 'is_active' => true]
                );
            }
        }

        // Split shift on the same day for the first doctor (Wednesday = 3)
        $first = DoctorProfile::first();
        DoctorSchedule::firstOrCreate(
            ['doctor_profile_id' => $first->id, 'day_of_week' => 3, 'start_time' => '09:00'],
            ['end_time' => '12:00', 'is_active' => true]
        );
        DoctorSchedule::firstOrCreate(
            ['doctor_profile_id' => $first->id, 'day_of_week' => 3, 'start_time' => '16:00'],
            ['end_time' => '20:00', 'is_active' => true]
        );

        // Receptionist
        $receptionist = User::firstOrCreate(
            ['phone' => '0500000201'],
            ['name' => 'Reception Staff', 'password' => 'Password@123', 'is_active' => true]
        );
        $receptionist->syncRoles([RoleName::Receptionist->value]);

        // Patients
        foreach ([['Mohammed Alsalem', '0500000301'], ['Noura Alqahtani', '0500000302'], ['Omar Alharbi', '0500000303']] as [$name, $phone]) {
            $patient = User::firstOrCreate(
                ['phone' => $phone],
                ['name' => $name, 'password' => 'Password@123', 'is_active' => true]
            );
            $patient->syncRoles([RoleName::Patient->value]);
            PatientProfile::firstOrCreate(['user_id' => $patient->id]);
        }

        // The third patient is restricted (two no-shows) to demonstrate the restriction rule
        PatientProfile::where('user_id', User::where('phone', '0500000303')->value('id'))
            ->update(['is_restricted' => true, 'restricted_until' => now()->addWeeks(2)]);
    }
}