<?php

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\Package;
use App\Models\PhotographerProfile;
use App\Models\ScheduleBlock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_create_booking_and_conflicts_return_409(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $clientToken = $client->createToken('photogo-app')->plainTextToken;

        $photographer = User::factory()->create(['role' => 'photographer']);
        $profile = PhotographerProfile::create([
            'user_id' => $photographer->id,
            'verification_status' => 'verified',
        ]);
        $photographerToken = $photographer->createToken('photogo-app')->plainTextToken;

        $package = Package::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Portrait 2 Hours',
            'price' => 1250000,
            'duration_minutes' => 120,
            'max_photos' => 60,
            'is_active' => true,
        ]);

        // Photographer role cannot create booking
        $this->withToken($photographerToken)
            ->postJson('/api/bookings', [
                'photographer_profile_id' => $profile->id,
                'package_id' => $package->id,
                'scheduled_at' => '2027-01-05 10:00:00',
            ])
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();

        // Client creates booking 10:00 - 12:00
        $createResponse = $this->withToken($clientToken)
            ->postJson('/api/bookings', [
                'photographer_profile_id' => $profile->id,
                'package_id' => $package->id,
                'scheduled_at' => '2027-01-05 10:00:00',
                'location_address' => 'Kota Tua Jakarta',
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_amount', 1250000)
            ->assertJsonPath('data.status', 'pending_payment');

        // Overlapping booking 11:00 - 13:00 must return 409 Conflict
        $this->withToken($clientToken)
            ->postJson('/api/bookings', [
                'photographer_profile_id' => $profile->id,
                'package_id' => $package->id,
                'scheduled_at' => '2027-01-05 11:00:00',
            ])
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        // Schedule block 14:00 - 16:00 causes 409 for 13:00 - 15:00
        ScheduleBlock::create([
            'photographer_profile_id' => $profile->id,
            'start_at' => '2027-01-05 14:00:00',
            'end_at' => '2027-01-05 16:00:00',
            'reason' => 'Break',
        ]);

        $this->withToken($clientToken)
            ->postJson('/api/bookings', [
                'photographer_profile_id' => $profile->id,
                'package_id' => $package->id,
                'scheduled_at' => '2027-01-05 13:00:00',
            ])
            ->assertStatus(409);

        // Adjacent slot 12:00 - 14:00 does NOT overlap (10-12 or 14-16) and succeeds
        $this->withToken($clientToken)
            ->postJson('/api/bookings', [
                'photographer_profile_id' => $profile->id,
                'package_id' => $package->id,
                'scheduled_at' => '2027-01-05 12:00:00',
            ])
            ->assertStatus(201);
    }

    public function test_booking_rejects_unverified_photographer_or_invalid_package(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $token = $client->createToken('photogo-app')->plainTextToken;

        $pendingPhotographer = User::factory()->create(['role' => 'photographer']);
        $pendingProfile = PhotographerProfile::create([
            'user_id' => $pendingPhotographer->id,
            'verification_status' => 'pending',
        ]);
        $pkg = Package::create([
            'photographer_profile_id' => $pendingProfile->id,
            'title' => 'Pack',
            'price' => 500000,
            'duration_minutes' => 60,
            'max_photos' => 20,
            'is_active' => true,
        ]);

        $this->withToken($token)
            ->postJson('/api/bookings', [
                'photographer_profile_id' => $pendingProfile->id,
                'package_id' => $pkg->id,
                'scheduled_at' => '2027-01-06 10:00:00',
            ])
            ->assertStatus(422);
    }

    public function test_authorized_users_can_view_and_cancel_bookings(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $otherClient = User::factory()->create(['role' => 'client']);
        $photographer = User::factory()->create(['role' => 'photographer']);
        $profile = PhotographerProfile::create([
            'user_id' => $photographer->id,
            'verification_status' => 'verified',
        ]);
        $package = Package::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Studio Pack',
            'price' => 800000,
            'duration_minutes' => 60,
            'max_photos' => 30,
            'is_active' => true,
        ]);

        $booking = Booking::create([
            'booking_code' => 'PG-SHOW-01',
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'package_id' => $package->id,
            'scheduled_at' => '2027-01-07 10:00:00',
            'end_at' => '2027-01-07 11:00:00',
            'total_amount' => 800000,
            'status' => 'confirmed',
        ]);

        $clientToken = $client->createToken('photogo-app')->plainTextToken;
        $otherToken = $otherClient->createToken('photogo-app')->plainTextToken;
        $photographerToken = $photographer->createToken('photogo-app')->plainTextToken;

        $this->withToken($clientToken)->getJson('/api/bookings')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->app['auth']->forgetGuards();
        $this->withToken($photographerToken)->getJson('/api/bookings')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->getJson('/api/bookings')->assertStatus(200)->assertJsonCount(0, 'data');

        $this->withToken($otherToken)->getJson("/api/bookings/{$booking->id}")->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->withToken($clientToken)->getJson("/api/bookings/{$booking->id}")->assertStatus(200);
        $this->app['auth']->forgetGuards();
        $this->withToken($photographerToken)->getJson("/api/bookings/{$booking->id}")->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->postJson("/api/bookings/{$booking->id}/cancel")->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->withToken($clientToken)
            ->postJson("/api/bookings/{$booking->id}/cancel")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled');

        // Re-cancelling an already cancelled booking returns 409
        $this->app['auth']->forgetGuards();
        $this->withToken($photographerToken)
            ->postJson("/api/bookings/{$booking->id}/cancel")
            ->assertStatus(409);
    }
}
