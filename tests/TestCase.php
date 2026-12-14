<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends BaseTestCase
{
    protected function signInAdmin(array $overrides = []): User
    {
        $user = User::create(array_merge([
            'name'          => 'Test Admin',
            'username'      => 'admin',
            'email'         => 'admin@cct2.test',
            'password'      => Hash::make('secret123'),
            'is_admin'      => true,
            'is_hidden'     => false,
            'module_access' => null,
        ], $overrides));

        $this->actingAs($user);

        return $user;
    }
}
