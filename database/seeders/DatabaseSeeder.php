<?php

namespace Database\Seeders;

use Database\Seeders\Demo\DemoBooksSeeder;
use Database\Seeders\Demo\DemoFeesSeeder;
use Database\Seeders\Demo\DemoGuardiansSeeder;
use Database\Seeders\Demo\DemoIdentitySeeder;
use Database\Seeders\Demo\DemoPlansSeeder;
use Database\Seeders\Demo\DemoSchoolSetupSeeder;
use Database\Seeders\Demo\DemoStaffSeeder;
use Database\Seeders\Demo\DemoStudentsSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Platform master data and the demo organization are added here as they are built.
     */
    public function run(): void
    {
        if (app()->environment('local')) {
            $this->call(DemoIdentitySeeder::class);
            $this->call(DemoPlansSeeder::class);
            $this->call(DemoSchoolSetupSeeder::class);
            $this->call(DemoStudentsSeeder::class);
            $this->call(DemoGuardiansSeeder::class);
            $this->call(DemoStaffSeeder::class);
            $this->call(DemoBooksSeeder::class);
            $this->call(DemoFeesSeeder::class);
        }
    }
}
