<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CpeSeeder::class,          // 14 stages, multipliers, core CPE settings
            DefaultAdminSeeder::class, // admin / admin123 (only if no admin exists)
            DemoEntriesSeeder::class,  // 18 demo BC clients across all sections
        ]);
    }
}
