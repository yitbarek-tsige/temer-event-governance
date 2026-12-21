<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_administrator_cannot_manage_user_accounts(): void
    {
        $employee = $this->createUser('employee@temer.et', ['employee']);

        $this->actingAs($employee)->get('/admin/users')->assertForbidden();
    }

    public function test_system_administrator_can_view_the_user_management_page(): void
    {
        $administrator = $this->createUser('admin@temer.et', ['system_admin']);

        $this->actingAs($administrator)->get('/admin/users')
            ->assertOk()
            ->assertSee('User management')
            ->assertSee('System Administrator');
    }

    public function test_system_administrator_can_create_a_user_with_assigned_roles(): void
    {
        $administrator = $this->createUser('admin@temer.et', ['system_admin']);
        $password = 'SecurePassword123!';

        $this->actingAs($administrator)->post('/admin/users', [
            'name' => 'Event Planner',
            'email' => 'planner@temer.et',
            'department' => 'Events',
            'roles' => ['employee', 'event'],
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect('/admin/users')
            ->assertSessionHas('ok', 'User created.');

        $user = User::where('email', 'planner@temer.et')->firstOrFail();
        $this->assertSame(['employee', 'event'], $user->roles);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_system_administrator_can_update_a_users_role_and_profile(): void
    {
        $administrator = $this->createUser('admin@temer.et', ['system_admin']);
        $user = $this->createUser('employee@temer.et', ['employee']);

        $this->actingAs($administrator)->put("/admin/users/{$user->id}", [
            'name' => 'Event Planner',
            'email' => $user->email,
            'department' => 'Events',
            'roles' => ['event'],
        ])->assertRedirect('/admin/users')
            ->assertSessionHas('ok', 'User updated.');

        $this->assertSame('Event Planner', $user->fresh()->name);
        $this->assertSame(['event'], $user->fresh()->roles);
    }

    public function test_system_administrator_cannot_assign_an_unknown_role(): void
    {
        $administrator = $this->createUser('admin@temer.et', ['system_admin']);
        $password = 'SecurePassword123!';

        $this->actingAs($administrator)->post('/admin/users', [
            'name' => 'Unprivileged Account',
            'email' => 'unknown-role@temer.et',
            'roles' => ['superuser'],
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertSessionHasErrors('roles.0');

        $this->assertDatabaseMissing('users', ['email' => 'unknown-role@temer.et']);
    }

    public function test_last_system_administrator_cannot_remove_their_admin_role(): void
    {
        $administrator = $this->createUser('admin@temer.et', ['system_admin']);

        $this->actingAs($administrator)->put("/admin/users/{$administrator->id}", [
            'name' => $administrator->name,
            'email' => $administrator->email,
            'department' => $administrator->department,
            'roles' => ['employee'],
        ])->assertSessionHasErrors('roles');

        $this->assertSame(['system_admin'], $administrator->fresh()->roles);
    }

    public function test_production_database_seeding_does_not_create_shared_demo_accounts(): void
    {
        $environment = app()->environment();
        try {
            app()->detectEnvironment(static fn (): string => 'production');

            app(DatabaseSeeder::class)->run();

            $this->assertDatabaseMissing('users', ['email' => 'emp@temer.et']);
            $this->assertDatabaseHas('settings', ['k' => 'quote_threshold', 'v' => '30000']);
        } finally {
            app()->detectEnvironment(static fn (): string => $environment);
        }
    }

    private function createUser(string $email, array $roles): User
    {
        return User::create([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'ExistingPassword1!',
            'roles' => $roles,
            'department' => 'Testing',
        ]);
    }
}
