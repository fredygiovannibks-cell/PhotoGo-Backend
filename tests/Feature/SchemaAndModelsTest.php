<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\PhotoDelivery;
use App\Models\PhotographerProfile;
use App\Models\Portfolio;
use App\Models\Review;
use App\Models\ScheduleBlock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaAndModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_photogo_tables_and_columns_exist(): void
    {
        $expectedTables = [
            'users' => ['id', 'name', 'email', 'password', 'role', 'phone', 'avatar_url', 'is_active', 'created_at', 'updated_at'],
            'photographer_profiles' => ['id', 'user_id', 'bio', 'city', 'category', 'experience_years', 'is_available', 'verification_status', 'rejection_reason', 'avg_rating', 'review_count', 'held_balance', 'available_balance', 'pending_payout', 'created_at', 'updated_at'],
            'packages' => ['id', 'photographer_profile_id', 'title', 'description', 'price', 'duration_minutes', 'max_photos', 'is_active', 'created_at', 'updated_at'],
            'portfolios' => ['id', 'photographer_profile_id', 'title', 'category', 'image_url', 'image_path', 'created_at', 'updated_at'],
            'bookings' => ['id', 'booking_code', 'client_id', 'photographer_profile_id', 'package_id', 'scheduled_at', 'end_at', 'location_address', 'total_amount', 'status', 'created_at', 'updated_at'],
            'schedule_blocks' => ['id', 'photographer_profile_id', 'start_at', 'end_at', 'reason', 'created_at', 'updated_at'],
            'payments' => ['id', 'booking_id', 'order_code', 'gateway', 'payment_method', 'amount', 'status', 'paid_at', 'created_at', 'updated_at'],
            'conversations' => ['id', 'booking_id', 'client_id', 'photographer_id', 'last_message_at', 'created_at', 'updated_at'],
            'messages' => ['id', 'conversation_id', 'sender_id', 'body', 'attachment_url', 'read_at', 'created_at', 'updated_at'],
            'photo_deliveries' => ['id', 'booking_id', 'uploaded_by', 'file_url', 'file_path', 'caption', 'created_at', 'updated_at'],
            'reviews' => ['id', 'booking_id', 'client_id', 'photographer_profile_id', 'rating', 'comment', 'created_at', 'updated_at'],
            'payouts' => ['id', 'photographer_profile_id', 'amount', 'bank_name', 'account_number', 'account_holder', 'status', 'admin_note', 'paid_at', 'created_at', 'updated_at'],
        ];

        foreach ($expectedTables as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
            $this->assertTrue(Schema::hasColumns($table, $columns), "Missing columns in {$table}");
        }

        $this->assertTrue(Schema::hasIndex('bookings', ['photographer_profile_id', 'scheduled_at', 'end_at']));
        $this->assertTrue(Schema::hasIndex('bookings', ['client_id', 'status']));
    }

    public function test_eloquent_models_casts_and_relationships_work_consistently(): void
    {
        $client = User::create([
            'name' => 'Rina Client',
            'email' => 'rina@photogo.test',
            'password' => Hash::make('secret123'),
            'role' => 'client',
            'phone' => '081111111111',
            'avatar_url' => 'https://example.com/client.jpg',
            'is_active' => true,
        ]);

        $photographerUser = User::create([
            'name' => 'Dito Photographer',
            'email' => 'dito@photogo.test',
            'password' => Hash::make('secret123'),
            'role' => 'photographer',
            'phone' => '082222222222',
            'avatar_url' => 'https://example.com/photographer.jpg',
            'is_active' => true,
        ]);

        $profile = PhotographerProfile::create([
            'user_id' => $photographerUser->id,
            'bio' => 'Wedding and portrait specialist',
            'city' => 'Jakarta',
            'category' => 'Wedding',
            'verification_status' => 'verified',
            'avg_rating' => 4.85,
            'review_count' => 12,
            'held_balance' => 500000,
            'available_balance' => 1500000,
            'pending_payout' => 250000,
        ]);

        $package = Package::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Silver Wedding',
            'description' => '3 hours coverage',
            'price' => 1500000,
            'duration_minutes' => 180,
            'max_photos' => 100,
            'is_active' => true,
        ]);

        $portfolio = Portfolio::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Outdoor Prewedding',
            'category' => 'Prewedding',
            'image_url' => 'https://example.com/portfolio.jpg',
            'image_path' => 'portfolios/outdoor.jpg',
        ]);

        $scheduledAt = Carbon::parse('2026-12-25 09:00:00');
        $endAt = Carbon::parse('2026-12-25 12:00:00');

        $booking = Booking::create([
            'booking_code' => 'PG-20261225-0001',
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'package_id' => $package->id,
            'scheduled_at' => $scheduledAt,
            'end_at' => $endAt,
            'location_address' => 'Taman Menteng, Jakarta',
            'total_amount' => 1500000,
            'status' => 'confirmed',
        ]);

        $scheduleBlock = ScheduleBlock::create([
            'photographer_profile_id' => $profile->id,
            'start_at' => '2026-12-26 08:00:00',
            'end_at' => '2026-12-26 17:00:00',
            'reason' => 'Personal leave',
        ]);

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'order_code' => 'ORD-20261225-0001',
            'gateway' => 'midtrans',
            'payment_method' => 'qris',
            'amount' => 1500000,
            'status' => 'paid',
            'paid_at' => '2026-12-20 19:00:00',
        ]);

        $conversation = Conversation::create([
            'booking_id' => $booking->id,
            'client_id' => $client->id,
            'photographer_id' => $photographerUser->id,
            'last_message_at' => '2026-12-20 19:05:00',
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $client->id,
            'body' => 'Halo kak, titik kumpul di gerbang utama ya.',
            'attachment_url' => null,
            'read_at' => '2026-12-20 19:06:00',
        ]);

        $delivery = PhotoDelivery::create([
            'booking_id' => $booking->id,
            'uploaded_by' => $photographerUser->id,
            'file_url' => 'https://example.com/deliveries/photo-1.jpg',
            'file_path' => 'deliveries/photo-1.jpg',
            'caption' => 'Edited highlight',
        ]);

        $review = Review::create([
            'booking_id' => $booking->id,
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'rating' => 5,
            'comment' => 'Hasil foto sangat memuaskan!',
        ]);

        $payout = Payout::create([
            'photographer_profile_id' => $profile->id,
            'amount' => 1000000,
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'Dito Photographer',
            'status' => 'paid',
            'admin_note' => 'Transferred via BCA',
            'paid_at' => '2026-12-27 10:00:00',
        ]);

        $this->assertTrue($client->is_active);
        $this->assertSame('4.85', $profile->avg_rating);
        $this->assertIsInt($profile->held_balance);
        $this->assertIsBool($package->is_active);
        $this->assertInstanceOf(Carbon::class, $booking->scheduled_at);
        $this->assertInstanceOf(Carbon::class, $scheduleBlock->start_at);
        $this->assertInstanceOf(Carbon::class, $payment->paid_at);
        $this->assertInstanceOf(Carbon::class, $conversation->last_message_at);
        $this->assertInstanceOf(Carbon::class, $message->read_at);
        $this->assertInstanceOf(Carbon::class, $payout->paid_at);

        $this->assertSame($profile->id, $photographerUser->photographerProfile->id);
        $this->assertSame($photographerUser->id, $profile->user->id);
        $this->assertCount(1, $profile->packages);
        $this->assertCount(1, $profile->portfolios);
        $this->assertCount(1, $profile->bookings);
        $this->assertCount(1, $profile->scheduleBlocks);
        $this->assertCount(1, $profile->reviews);
        $this->assertCount(1, $profile->payouts);
        $this->assertSame($package->id, $portfolio->photographerProfile->packages->first()->id);

        $this->assertSame($client->id, $booking->client->id);
        $this->assertSame($profile->id, $booking->photographerProfile->id);
        $this->assertSame($package->id, $booking->package->id);
        $this->assertCount(1, $booking->payments);
        $this->assertCount(1, $booking->conversations);
        $this->assertCount(1, $booking->photoDeliveries);
        $this->assertSame($review->id, $booking->review->id);

        $this->assertCount(1, $client->clientBookings);
        $this->assertCount(1, $client->clientConversations);
        $this->assertCount(1, $photographerUser->photographerConversations);
        $this->assertCount(1, $client->sentMessages);
        $this->assertCount(1, $photographerUser->uploadedPhotoDeliveries);
        $this->assertCount(1, $client->reviews);

        $this->assertSame($booking->id, $conversation->booking->id);
        $this->assertSame($client->id, $conversation->client->id);
        $this->assertSame($photographerUser->id, $conversation->photographer->id);
        $this->assertCount(1, $conversation->messages);
        $this->assertSame($conversation->id, $message->conversation->id);
        $this->assertSame($client->id, $message->sender->id);
        $this->assertSame($booking->id, $delivery->booking->id);
        $this->assertSame($photographerUser->id, $delivery->uploader->id);
        $this->assertSame($booking->id, $review->booking->id);
        $this->assertSame($client->id, $review->client->id);
        $this->assertSame($profile->id, $review->photographerProfile->id);
        $this->assertSame($profile->id, $payout->photographerProfile->id);
        $this->assertSame($booking->id, $payment->booking->id);
    }
}
