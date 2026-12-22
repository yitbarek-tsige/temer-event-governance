<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_limited_to_five_attempts_per_email_and_ip_each_minute(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/login')->post('/login', [
                'email' => 'unknown@temer.et',
                'password' => 'wrong-password',
            ])->assertRedirect('/login')
                ->assertSessionHasErrors('email');
        }

        $this->post('/login', [
            'email' => 'unknown@temer.et',
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }
}
