<?php

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\Package;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentAndDeliveryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_payment_delivery_completion_and_review_flow(): void
    {
        Storage::fake('public');

        $client = User::factory()->create(['role' => 'client']);
        $otherClient = User::factory()->create(['role' => 'client']);
        $photographer = User::factory()->create(['role' => 'photographer']);
        $profile = PhotographerProfile::create([
            'user_id' => $photographer->id,
            'verification_status' => 'verified',
        ]);
        $package = Package::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Wedding Silver',
            'price' => 2000000,
            'duration_minutes' => 120,
            'max_photos' => 80,
            'is_active' => true,
        ]);

        $booking = Booking::create([
            'booking_code' => 'PG-FLOW-001',
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'package_id' => $package->id,
            'scheduled_at' => '2027-02-01 10:00:00',
            'end_at' => '2027-02-01 12:00:00',
            'total_amount' => 2000000,
            'status' => 'pending_payment',
        ]);

        $clientToken = $client->createToken('photogo-app')->plainTextToken;
        $otherToken = $otherClient->createToken('photogo-app')->plainTextToken;
        $photographerToken = $photographer->createToken('photogo-app')->plainTextToken;

        // Other client cannot pay
        $this->withToken($otherToken)
            ->postJson("/api/bookings/{$booking->id}/pay", ['payment_method' => 'qris'])
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();

        // Owner client initiates payment
        $payResponse = $this->withToken($clientToken)
            ->postJson("/api/bookings/{$booking->id}/pay", [
                'gateway' => 'midtrans',
                'payment_method' => 'qris',
            ]);

        $payResponse->assertStatus(201)
            ->assertJsonPath('data.payment.amount', 2000000)
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.booking_status', 'pending_payment');

        $orderCode = $payResponse->json('data.order_code');

        // Webhook confirms payment and is idempotent on repeat
        $this->postJson('/api/payments/webhook', [
            'order_code' => $orderCode,
            'status' => 'paid',
        ])->assertStatus(200)
            ->assertJsonPath('data.payment.status', 'paid')
            ->assertJsonPath('data.booking.status', 'confirmed');

        $this->postJson('/api/payments/webhook', [
            'order_code' => $orderCode,
            'status' => 'paid',
        ])->assertStatus(200);

        $profile->refresh();
        $this->assertSame(2000000, $profile->held_balance);
        $this->assertSame(0, $profile->available_balance);

        // Client & photographer can check payment status
        $this->withToken($clientToken)
            ->getJson("/api/bookings/{$booking->id}/payment-status")
            ->assertStatus(200)
            ->assertJsonPath('data.booking_status', 'confirmed')
            ->assertJsonPath('data.latest_payment.status', 'paid');

        $this->app['auth']->forgetGuards();

        // Photographer starts session then uploads photo deliveries
        $this->withToken($photographerToken)
            ->postJson("/api/bookings/{$booking->id}/start")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'in_progress');

        $deliveryResponse = $this->withToken($photographerToken)
            ->post("/api/bookings/{$booking->id}/deliveries", [
                'caption' => 'Edited batch',
                'photos' => [
                    UploadedFile::fake()->image('shot1.jpg', 800, 600),
                    UploadedFile::fake()->image('shot2.png', 800, 600),
                ],
            ], ['Accept' => 'application/json']);

        $deliveryResponse->assertStatus(201)
            ->assertJsonPath('data.booking.status', 'delivered')
            ->assertJsonCount(2, 'data.deliveries');

        foreach ($deliveryResponse->json('data.deliveries') as $delivery) {
            Storage::disk('public')->assertExists($delivery['file_path']);
        }

        $this->app['auth']->forgetGuards();

        // Client views deliveries and completes booking -> releases held_balance to available_balance
        $this->withToken($clientToken)
            ->getJson("/api/bookings/{$booking->id}/deliveries")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.deliveries');

        $this->withToken($clientToken)
            ->postJson("/api/bookings/{$booking->id}/complete")
            ->assertStatus(200)
            ->assertJsonPath('data.booking.status', 'completed')
            ->assertJsonPath('data.released_amount', 2000000);

        $profile->refresh();
        $this->assertSame(0, $profile->held_balance);
        $this->assertSame(2000000, $profile->available_balance);

        // Client posts review, recalculating avg_rating & review_count
        $this->withToken($clientToken)
            ->postJson("/api/bookings/{$booking->id}/reviews", [
                'rating' => 5,
                'comment' => 'Hasil foto luar biasa!',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.avg_rating', '5.00')
            ->assertJsonPath('data.review_count', 1);

        // Duplicate review rejected with 409
        $this->withToken($clientToken)
            ->postJson("/api/bookings/{$booking->id}/reviews", [
                'rating' => 4,
            ])
            ->assertStatus(409);

        // Public reviews endpoint lists the review
        $this->getJson("/api/photographers/{$profile->id}/reviews")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.rating', 5);
    }

    public function test_expired_webhook_updates_payment_and_booking_to_expired(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $photographer = User::factory()->create(['role' => 'photographer']);
        $profile = PhotographerProfile::create([
            'user_id' => $photographer->id,
            'verification_status' => 'verified',
        ]);
        $package = Package::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Mini',
            'price' => 400000,
            'duration_minutes' => 60,
            'max_photos' => 25,
            'is_active' => true,
        ]);

        $booking = Booking::create([
            'booking_code' => 'PG-EXP-001',
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'package_id' => $package->id,
            'scheduled_at' => '2027-02-02 10:00:00',
            'end_at' => '2027-02-02 11:00:00',
            'total_amount' => 400000,
            'status' => 'pending_payment',
        ]);

        $clientToken = $client->createToken('photogo-app')->plainTextToken;
        $orderCode = $this->withToken($clientToken)
            ->postJson("/api/bookings/{$booking->id}/pay", ['payment_method' => 'virtual_account'])
            ->assertStatus(201)
            ->json('data.order_code');

        $this->postJson('/api/payments/webhook', [
            'order_code' => $orderCode,
            'status' => 'expired',
        ])->assertStatus(200)
            ->assertJsonPath('data.payment.status', 'expired')
            ->assertJsonPath('data.booking.status', 'expired');
    }
}
