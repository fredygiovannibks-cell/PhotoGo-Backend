<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id_user');
            $table->string('name');
            $table->string('email')->unique();
            $table->text('password');
            $table->string('role');
            $table->string('phone')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function test_user_can_register_with_valid_data(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'secret123',
            'phone' => '081234567890',
        ]);

        $response->assertStatus(201)
            ->assertExactJson([
                'status' => true,
                'message' => 'Registrasi berhasil',
                'data' => [
                    'id_user' => 1,
                    'name' => 'Budi Santoso',
                    'email' => 'budi@example.com',
                    'role' => 'client',
                    'phone' => '081234567890',
                ],
            ]);

        $user = User::where('email', 'budi@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('client', $user->role);
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertNotNull($user->created_at);
    }

    public function test_user_can_register_without_phone(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Siti Aminah',
            'email' => 'siti@example.com',
            'password' => 'secret123',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'status' => true,
                'message' => 'Registrasi berhasil',
                'data' => [
                    'name' => 'Siti Aminah',
                    'email' => 'siti@example.com',
                    'role' => 'client',
                    'phone' => null,
                ],
            ]);
    }

    public function test_register_validates_required_and_unique_fields(): void
    {
        User::create([
            'name' => 'Existing User',
            'email' => 'existing@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'client',
            'phone' => null,
        ]);

        $response = $this->postJson('/api/register', [
            'name' => '',
            'email' => 'existing@example.com',
            'password' => '123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::create([
            'name' => 'Andi Photographer',
            'email' => 'andi@example.com',
            'password' => Hash::make('password123'),
            'role' => 'photographer',
            'phone' => '089876543210',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'andi@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertExactJson([
                'status' => true,
                'message' => 'Login berhasil',
                'data' => [
                    'id_user' => $user->id_user,
                    'name' => 'Andi Photographer',
                    'email' => 'andi@example.com',
                    'role' => 'photographer',
                    'phone' => '089876543210',
                ],
            ]);
    }

    public function test_login_fails_with_invalid_password(): void
    {
        User::create([
            'name' => 'Andi Photographer',
            'email' => 'andi@example.com',
            'password' => Hash::make('password123'),
            'role' => 'photographer',
            'phone' => null,
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'andi@example.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(401)
            ->assertExactJson([
                'status' => false,
                'message' => 'Email atau password salah',
            ]);
    }

    public function test_login_fails_when_user_not_found(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(401)
            ->assertExactJson([
                'status' => false,
                'message' => 'Email atau password salah',
            ]);
    }
}
