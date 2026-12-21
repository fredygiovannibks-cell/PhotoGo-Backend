<?php

namespace Tests\Feature\Api;

use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_register_and_receive_sanctum_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Rina Client',
            'email' => 'rina@photogo.test',
            'password' => 'password123',
            'role' => 'client',
            'phone' => '081234567890',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'rina@photogo.test')
            ->assertJsonPath('data.user.role', 'client')
            ->assertJsonPath('data.photographer_profile', null);

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertDatabaseHas('users', [
            'email' => 'rina@photogo.test',
            'role' => 'client',
            'is_active' => 1,
        ]);
        $this->assertDatabaseCount('photographer_profiles', 0);
    }

    public function test_photographer_register_creates_pending_profile(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Dito Studio',
            'email' => 'dito@photogo.test',
            'password' => 'password123',
            'role' => 'photographer',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'photographer')
            ->assertJsonPath('data.photographer_profile.verification_status', 'pending');

        $this->assertDatabaseHas('photographer_profiles', [
            'user_id' => $response->json('data.user.id'),
            'verification_status' => 'pending',
        ]);
    }

    public function test_register_validates_inputs(): void
    {
        User::factory()->create(['email' => 'taken@photogo.test']);

        $response = $this->postJson('/api/register', [
            'name' => '',
            'email' => 'taken@photogo.test',
            'password' => 'short',
            'role' => 'admin',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password', 'role']);
    }

    public function test_active_user_can_login_and_receive_verification_status(): void
    {
        $user = User::factory()->create([
            'email' => 'photographer@photogo.test',
            'password' => Hash::make('password123'),
            'role' => 'photographer',
            'is_active' => true,
        ]);

        PhotographerProfile::create([
            'user_id' => $user->id,
            'verification_status' => 'verified',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'photographer@photogo.test',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.user.id', $user->id);
        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'inactive@photogo.test',
            'password' => Hash::make('password123'),
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'inactive@photogo.test',
            'password' => 'password123',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_login_fails_with_wrong_credentials(): void
    {
        User::factory()->create([
            'email' => 'user@photogo.test',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'user@photogo.test',
            'password' => 'wrongpass',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('success', false);
    }

    public function test_authenticated_user_can_fetch_me_and_logout(): void
    {
        $user = User::factory()->create([
            'role' => 'photographer',
        ]);
        PhotographerProfile::create([
            'user_id' => $user->id,
            'verification_status' => 'pending',
        ]);

        $token = $user->createToken('photogo-app')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.photographer_profile.verification_status', 'pending');

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertStatus(401);
    }
}
