<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAndUsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);
    }

    public function test_guests_are_redirected_to_login_across_protected_modules(): void
    {
        $this->get(route('home'))->assertRedirect(route('login'));
        $this->get(route('entries.index'))->assertRedirect(route('login'));
        $this->get(route('sales-manager.index'))->assertRedirect(route('login'));
        $this->get(route('calling-system.index'))->assertRedirect(route('login'));
        $this->get(route('cpe.index'))->assertRedirect(route('login'));
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    public function test_user_can_sign_in_with_username_or_email_and_sign_out(): void
    {
        $caller = User::create([
            'name'          => 'Western Caller',
            'username'      => 'Western Caller',
            'email'         => null,
            'password'      => Hash::make('callpass99'),
            'is_admin'      => false,
            'is_hidden'     => false,
            'module_access' => ['calling_system'],
        ]);

        // Wrong password fails
        $this->post(route('login.attempt'), [
            'login'    => 'western caller',
            'password' => 'wrong',
        ])->assertSessionHasErrors('login');

        // Case-insensitive username succeeds and lands directly on Calling System
        $this->post(route('login.attempt'), [
            'login'    => 'western caller',
            'password' => 'callpass99',
        ])->assertRedirect(route('calling-system.index'));

        $this->assertAuthenticatedAs($caller);

        // Logout works
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_module_access_control_enforces_permissions_and_v1_aliases(): void
    {
        $caller = User::create([
            'name'          => 'Western Caller',
            'username'      => 'caller1',
            'email'         => null,
            'password'      => Hash::make('pass1234'),
            'is_admin'      => false,
            'module_access' => ['calling_system'],
        ]);

        $this->actingAs($caller);

        // Hitting `/` without dashboard permission redirects smoothly to first allowed module
        $this->get(route('home'))->assertRedirect(route('calling-system.index'));
        $this->get(route('calling-system.index'))->assertOk();
        $this->get(route('sales-manager.index'))->assertForbidden();
        $this->get(route('cpe.index'))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('sections.index', ['section' => 'future']))->assertForbidden();

        // Legacy v1 module alias `route_entry` grants access to `entries`
        $tech = User::create([
            'name'          => 'Technology',
            'username'      => 'Technology',
            'email'         => null,
            'password'      => Hash::make('pass1234'),
            'is_admin'      => false,
            'module_access' => ['route_entry', 'cpe_settings'],
        ]);

        $this->actingAs($tech);
        $this->get(route('entries.create'))->assertOk();
        $this->get(route('cpe.index'))->assertOk();
        $this->get(route('calling-system.index'))->assertForbidden();
    }

    public function test_admin_user_crud_and_hidden_admin_protection(): void
    {
        $admin = $this->signInAdmin();

        $hidden = User::create([
            'name'      => 'Hidden Admin',
            'username'  => 'temp_admin',
            'email'     => null,
            'password'  => Hash::make('hidden99'),
            'is_admin'  => true,
            'is_hidden' => true,
        ]);

        // Hidden admin never shows in list and cannot be edited/deleted via UI
        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee('Test Admin')
            ->assertDontSee('temp_admin');

        $this->put(route('users.update', $hidden), [
            'name'     => 'Hacked',
            'username' => 'temp_admin',
            'is_admin' => '1',
        ])->assertNotFound();

        $this->delete(route('users.destroy', $hidden))->assertNotFound();

        // Admin creates a new team member without email
        $this->post(route('users.store'), [
            'name'          => 'Bharat',
            'username'      => 'Bharat',
            'email'         => '',
            'password'      => 'secret789',
            'module_access' => ['entries', 'sales_manager', 'calling_system'],
        ])->assertRedirect(route('users.index'));

        $bharat = User::query()->where('username', 'Bharat')->firstOrFail();
        $this->assertNull($bharat->email);
        $this->assertFalse($bharat->isAdmin());
        $this->assertTrue($bharat->canAccessModule('sales_manager'));
        $this->assertFalse($bharat->canAccessModule('cpe_settings'));

        // Admin updates Bharat's modules and resets password
        $this->put(route('users.update', $bharat), [
            'name'          => 'Bharat Updated',
            'username'      => 'Bharat',
            'password'      => 'newpass999',
            'module_access' => ['sales_manager', 'cpe_settings'],
        ])->assertRedirect(route('users.index'));

        $bharat->refresh();
        $this->assertSame('Bharat Updated', $bharat->name);
        $this->assertTrue(Hash::check('newpass999', $bharat->password));
        $this->assertTrue($bharat->canAccessModule('cpe_settings'));
        $this->assertFalse($bharat->canAccessModule('calling_system'));

        // Admin cannot demote or delete themselves
        $this->put(route('users.update', $admin), [
            'name'     => 'Test Admin',
            'username' => 'admin',
            'is_admin' => '0',
        ])->assertSessionHasErrors('user');

        $this->delete(route('users.destroy', $admin))->assertSessionHasErrors('user');

        // Admin deletes Bharat
        $this->delete(route('users.destroy', $bharat))->assertRedirect(route('users.index'));
        $this->assertDatabaseMissing('users', ['id' => $bharat->id]);
    }

    public function test_any_authenticated_user_can_change_their_own_password(): void
    {
        $caller = User::create([
            'name'          => 'Western Caller',
            'username'      => 'caller_pw',
            'email'         => null,
            'password'      => Hash::make('oldpass123'),
            'is_admin'      => false,
            'module_access' => ['calling_system'],
        ]);

        // Guest cannot access password page
        $this->get(route('account.password.edit'))->assertRedirect(route('login'));

        $this->actingAs($caller);

        $this->get(route('account.password.edit'))
            ->assertOk()
            ->assertSee('Change Password')
            ->assertSee('Western Caller');

        // Wrong current password rejected
        $this->put(route('account.password.update'), [
            'current_password'      => 'wrongpass',
            'password'              => 'newpass456',
            'password_confirmation' => 'newpass456',
        ])->assertSessionHasErrors('current_password');

        // Mismatched confirmation rejected
        $this->put(route('account.password.update'), [
            'current_password'      => 'oldpass123',
            'password'              => 'newpass456',
            'password_confirmation' => 'different999',
        ])->assertSessionHasErrors('password');

        // Valid update succeeds
        $this->put(route('account.password.update'), [
            'current_password'      => 'oldpass123',
            'password'              => 'newpass456',
            'password_confirmation' => 'newpass456',
        ])->assertRedirect(route('account.password.edit'))
            ->assertSessionHas('status', 'Your password has been updated.');

        $caller->refresh();
        $this->assertTrue(Hash::check('newpass456', $caller->password));

        // Logout and sign back in using the new password
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->post(route('login.attempt'), [
            'login'    => 'caller_pw',
            'password' => 'newpass456',
        ])->assertRedirect(route('calling-system.index'));
    }
}
