<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {

        $this->call([
            RBAC\PermissionSeeder::class,
            RBAC\SuperAdmin::class,
            RBAC\Receptionist::class,
            RBAC\Doctor::class,
            RBAC\Patient::class,
            DemoDataSeeder::class,
        ]);
    }
}
