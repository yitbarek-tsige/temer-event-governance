<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_change_their_display_name(): void
    {
        $user = User::create([
            'name' => 'Original Name',
            'email' => 'employee@temer.et',
            'password' => 'OriginalPassword1!',
            'roles' => ['employee'],
        ]);

        $this->actingAs($user)->put('/profile', ['name' => 'Updated Name'])
            ->assertRedirect()
            ->assertSessionHas('ok', 'Your profile was updated.');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Name',
        ]);
    }

    public function test_password_change_requires_the_current_password_and_stores_a_hashed_new_password(): void
    {
        $user = User::create([
            'name' => 'Employee',
            'email' => 'employee@temer.et',
            'password' => 'OriginalPassword1!',
            'roles' => ['employee'],
        ]);
        $newPassword = 'NewSecurePassword123!';

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'incorrect',
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertSessionHasErrors('current_password');
        $this->assertFalse(Hash::check($newPassword, $user->fresh()->password));

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'OriginalPassword1!',
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertRedirect()
            ->assertSessionHas('ok', 'Your password was changed.');

        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));
    }
}
