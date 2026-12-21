<?php

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\Package;
use App\Models\PhotographerProfile;
use App\Models\Portfolio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotographerManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_cannot_access_photographer_management_endpoints(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $token = $client->createToken('photogo-app')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/photographer/packages')
            ->assertStatus(403);
    }

    public function test_photographer_can_upload_list_and_delete_own_portfolio(): void
    {
        Storage::fake('public');

        $photographer = User::factory()->create(['role' => 'photographer']);
        $profile = PhotographerProfile::create(['user_id' => $photographer->id]);
        $token = $photographer->createToken('photogo-app')->plainTextToken;

        $otherPhotographer = User::factory()->create(['role' => 'photographer']);
        $otherProfile = PhotographerProfile::create(['user_id' => $otherPhotographer->id]);
        $otherPortfolio = Portfolio::create([
            'photographer_profile_id' => $otherProfile->id,
            'title' => 'Other Photo',
            'image_url' => 'https://example.com/other.jpg',
            'image_path' => 'portfolios/other.jpg',
        ]);

        $file = UploadedFile::fake()->image('wedding.jpg', 800, 600);

        $createResponse = $this->withToken($token)
            ->post('/api/photographer/portfolios', [
                'title' => 'Outdoor Session',
                'category' => 'Wedding',
                'image' => $file,
            ], ['Accept' => 'application/json']);

        $createResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Outdoor Session');

        $imagePath = $createResponse->json('data.image_path');
        $portfolioId = $createResponse->json('data.id');
        Storage::disk('public')->assertExists($imagePath);

        $this->withToken($token)
            ->getJson('/api/photographer/portfolios')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->withToken($token)
            ->deleteJson("/api/photographer/portfolios/{$otherPortfolio->id}")
            ->assertStatus(403);

        $this->withToken($token)
            ->deleteJson("/api/photographer/portfolios/{$portfolioId}")
            ->assertStatus(200);

        Storage::disk('public')->assertMissing($imagePath);
        $this->assertDatabaseMissing('portfolios', ['id' => $portfolioId]);
    }

    public function test_photographer_can_manage_packages_and_soft_deactivate_used_packages(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $photographer = User::factory()->create(['role' => 'photographer']);
        $profile = PhotographerProfile::create(['user_id' => $photographer->id]);
        $token = $photographer->createToken('photogo-app')->plainTextToken;

        $createResponse = $this->withToken($token)
            ->postJson('/api/photographer/packages', [
                'title' => 'Gold Package',
                'description' => 'Full day coverage',
                'price' => 3000000,
                'duration_minutes' => 240,
                'max_photos' => 150,
                'is_active' => true,
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.price', 3000000);
        $packageId = $createResponse->json('data.id');

        $this->withToken($token)
            ->patchJson("/api/photographer/packages/{$packageId}", [
                'title' => 'Gold Package Updated',
                'price' => 3200000,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Gold Package Updated')
            ->assertJsonPath('data.price', 3200000);

        // Unused package can be deleted permanently
        $unusedPackage = Package::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Unused Package',
            'price' => 500000,
            'duration_minutes' => 60,
            'max_photos' => 20,
            'is_active' => true,
        ]);

        $this->withToken($token)
            ->deleteJson("/api/photographer/packages/{$unusedPackage->id}")
            ->assertStatus(200);
        $this->assertDatabaseMissing('packages', ['id' => $unusedPackage->id]);

        // Used package is deactivated instead of deleted
        Booking::create([
            'booking_code' => 'PG-PKG-01',
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'package_id' => $packageId,
            'scheduled_at' => '2026-12-30 10:00:00',
            'end_at' => '2026-12-30 14:00:00',
            'total_amount' => 3200000,
            'status' => 'confirmed',
        ]);

        $this->withToken($token)
            ->deleteJson("/api/photographer/packages/{$packageId}")
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('packages', [
            'id' => $packageId,
            'is_active' => 0,
        ]);
    }

    public function test_photographer_can_create_schedule_block(): void
    {
        $photographer = User::factory()->create(['role' => 'photographer']);
        PhotographerProfile::create(['user_id' => $photographer->id]);
        $token = $photographer->createToken('photogo-app')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/photographer/schedule-blocks', [
                'start_at' => '2026-12-31 08:00:00',
                'end_at' => '2026-12-31 12:00:00',
                'reason' => 'Acara keluarga',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.reason', 'Acara keluarga');

        $this->withToken($token)
            ->postJson('/api/photographer/schedule-blocks', [
                'start_at' => '2026-12-31 12:00:00',
                'end_at' => '2026-12-31 10:00:00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_at']);
    }

    public function test_photographer_profile_persists_experience_years_and_availability(): void
    {
        $photographer = User::factory()->create([
            'name' => 'Dito Studio',
            'role' => 'photographer',
        ]);
        $profile = PhotographerProfile::create([
            'user_id' => $photographer->id,
            'city' => 'Bengkalis',
            'verification_status' => 'verified',
        ]);
        $token = $photographer->createToken('photogo-app')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/photographer/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.experience_years', 0)
            ->assertJsonPath('data.is_available', true);

        $this->withToken($token)
            ->putJson('/api/photographer/profile', [
                'bio' => 'Spesialis wedding & wisuda',
                'city' => 'Pekanbaru',
                'category' => 'Wedding',
                'experience_years' => 5,
                'is_available' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.bio', 'Spesialis wedding & wisuda')
            ->assertJsonPath('data.city', 'Pekanbaru')
            ->assertJsonPath('data.category', 'Wedding')
            ->assertJsonPath('data.experience', '5')
            ->assertJsonPath('data.experience_years', 5)
            ->assertJsonPath('data.is_available', false);

        // Reload profile to verify persistence across sessions/tabs
        $this->withToken($token)
            ->getJson('/api/photographer/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.bio', 'Spesialis wedding & wisuda')
            ->assertJsonPath('data.city', 'Pekanbaru')
            ->assertJsonPath('data.category', 'Wedding')
            ->assertJsonPath('data.experience', '5')
            ->assertJsonPath('data.experience_years', 5)
            ->assertJsonPath('data.is_available', false);

        // Partial PATCH using legacy experience string preserves is_available
        $this->withToken($token)
            ->patchJson('/api/photographer/profile', [
                'experience' => '7 tahun',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.experience_years', 7)
            ->assertJsonPath('data.is_available', false);

        $this->assertDatabaseHas('photographer_profiles', [
            'id' => $profile->id,
            'experience_years' => 7,
            'is_available' => 0,
        ]);
    }
}
