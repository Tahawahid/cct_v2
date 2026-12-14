<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DefaultAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (User::query()->where('is_admin', true)->exists()) {
            return;
        }

        User::create([
            'name'          => 'Admin',
            'username'      => 'admin',
            'email'         => 'admin@cct2.test',
            'password'      => Hash::make('admin123'),
            'is_admin'      => true,
            'is_hidden'     => false,
            'module_access' => null,
        ]);
    }
}
