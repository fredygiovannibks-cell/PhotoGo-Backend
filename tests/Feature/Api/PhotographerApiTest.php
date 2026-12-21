<?php

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\Package;
use App\Models\PhotographerProfile;
use App\Models\Portfolio;
use App\Models\Review;
use App\Models\ScheduleBlock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhotographerApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_lists_only_verified_active_photographers_and_supports_filters(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $u1 = User::factory()->create(['name' => 'Andi Wedding', 'role' => 'photographer', 'is_active' => true]);
        $p1 = PhotographerProfile::create([
            'user_id' => $u1->id,
            'bio' => 'Spesialis wedding Jakarta',
            'city' => 'Jakarta',
            'category' => 'Wedding',
            'verification_status' => 'verified',
            'avg_rating' => 4.90,
            'review_count' => 20,
        ]);
        $pkg1 = Package::create([
            'photographer_profile_id' => $p1->id,
            'title' => 'Wedding Basic',
            'price' => 2000000,
            'duration_minutes' => 120,
            'max_photos' => 80,
            'is_active' => true,
        ]);

        $u2 = User::factory()->create(['name' => 'Bima Graduation', 'role' => 'photographer', 'is_active' => true]);
        $p2 = PhotographerProfile::create([
            'user_id' => $u2->id,
            'bio' => 'Wisuda dan portrait',
            'city' => 'Bandung',
            'category' => 'Graduation',
            'verification_status' => 'verified',
            'avg_rating' => 4.50,
            'review_count' => 5,
        ]);
        Package::create([
            'photographer_profile_id' => $p2->id,
            'title' => 'Wisuda Hemat',
            'price' => 500000,
            'duration_minutes' => 60,
            'max_photos' => 40,
            'is_active' => true,
        ]);

        $pendingUser = User::factory()->create(['name' => 'Pending Photo', 'role' => 'photographer', 'is_active' => true]);
        PhotographerProfile::create([
            'user_id' => $pendingUser->id,
            'category' => 'Wedding',
            'verification_status' => 'pending',
        ]);

        $inactiveUser = User::factory()->create(['name' => 'Inactive Photo', 'role' => 'photographer', 'is_active' => false]);
        PhotographerProfile::create([
            'user_id' => $inactiveUser->id,
            'category' => 'Wedding',
            'verification_status' => 'verified',
        ]);

        // Booking conflict for p1 on 2026-12-28 10:00 - 12:00
        Booking::create([
            'booking_code' => 'PG-TEST-01',
            'client_id' => $client->id,
            'photographer_profile_id' => $p1->id,
            'package_id' => $pkg1->id,
            'scheduled_at' => '2026-12-28 10:00:00',
            'end_at' => '2026-12-28 12:00:00',
            'total_amount' => 2000000,
            'status' => 'confirmed',
        ]);

        // Base list returns only 2 verified active photographers, sorted rating_desc
        $this->getJson('/api/photographers')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $p1->id)
            ->assertJsonPath('data.1.id', $p2->id);

        // Sort price_asc
        $this->getJson('/api/photographers?sort=price_asc')
            ->assertStatus(200)
            ->assertJsonPath('data.0.id', $p2->id)
            ->assertJsonPath('data.1.id', $p1->id);

        // Filter q + category + min_price + min_rating
        $this->getJson('/api/photographers?q=Jakarta&category=wedding&min_price=1500000&max_price=2500000&min_rating=4.8')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        // Availability window filter excludes p1 when overlapping 10:30 - 11:30
        $this->getJson('/api/photographers?date=2026-12-28&start_time=10:30&end_time=11:30')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p2->id);
    }

    public function test_show_and_availability_return_photographer_details_and_occupied_slots(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $photographer = User::factory()->create(['role' => 'photographer']);
        $profile = PhotographerProfile::create([
            'user_id' => $photographer->id,
            'city' => 'Surabaya',
            'verification_status' => 'verified',
        ]);

        $activePkg = Package::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Active Pack',
            'price' => 750000,
            'duration_minutes' => 90,
            'max_photos' => 50,
            'is_active' => true,
        ]);
        Package::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Inactive Pack',
            'price' => 300000,
            'duration_minutes' => 60,
            'max_photos' => 20,
            'is_active' => false,
        ]);

        Portfolio::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Shot 1',
            'image_url' => 'https://example.com/1.jpg',
            'image_path' => 'portfolios/1.jpg',
        ]);

        $booking = Booking::create([
            'booking_code' => 'PG-AVAIL-01',
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'package_id' => $activePkg->id,
            'scheduled_at' => '2026-12-29 09:00:00',
            'end_at' => '2026-12-29 10:30:00',
            'total_amount' => 750000,
            'status' => 'pending_payment',
        ]);

        Booking::create([
            'booking_code' => 'PG-AVAIL-02',
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'package_id' => $activePkg->id,
            'scheduled_at' => '2026-12-29 13:00:00',
            'end_at' => '2026-12-29 14:30:00',
            'total_amount' => 750000,
            'status' => 'cancelled',
        ]);

        ScheduleBlock::create([
            'photographer_profile_id' => $profile->id,
            'start_at' => '2026-12-29 15:00:00',
            'end_at' => '2026-12-29 17:00:00',
            'reason' => 'Break',
        ]);

        Review::create([
            'booking_id' => $booking->id,
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'rating' => 5,
            'comment' => 'Mantap',
        ]);

        $this->getJson("/api/photographers/{$profile->id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.packages')
            ->assertJsonCount(1, 'data.portfolios')
            ->assertJsonCount(1, 'data.reviews');

        $this->getJson("/api/photographers/{$profile->id}/availability?date=2026-12-29")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.booked_slots')
            ->assertJsonCount(1, 'data.blocked_slots')
            ->assertJsonCount(2, 'data.unavailable_slots');
    }
}
