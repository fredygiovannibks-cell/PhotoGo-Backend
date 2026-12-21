<?php

namespace Tests\Feature\Api;

use App\Events\MessageSent;
use App\Models\Booking;
use App\Models\Package;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_participants_can_start_conversation_send_messages_and_track_unread_counts(): void
    {
        Storage::fake('public');
        Event::fake([MessageSent::class]);

        $client = User::factory()->create(['role' => 'client']);
        $outsider = User::factory()->create(['role' => 'client']);
        $photographer = User::factory()->create(['role' => 'photographer']);
        $profile = PhotographerProfile::create([
            'user_id' => $photographer->id,
            'verification_status' => 'verified',
        ]);
        $package = Package::create([
            'photographer_profile_id' => $profile->id,
            'title' => 'Chat Pack',
            'price' => 500000,
            'duration_minutes' => 60,
            'max_photos' => 20,
            'is_active' => true,
        ]);
        $booking = Booking::create([
            'booking_code' => 'PG-CHAT-001',
            'client_id' => $client->id,
            'photographer_profile_id' => $profile->id,
            'package_id' => $package->id,
            'scheduled_at' => '2027-02-10 10:00:00',
            'end_at' => '2027-02-10 11:00:00',
            'total_amount' => 500000,
            'status' => 'confirmed',
        ]);

        $clientToken = $client->createToken('photogo-app')->plainTextToken;
        $outsiderToken = $outsider->createToken('photogo-app')->plainTextToken;
        $photographerToken = $photographer->createToken('photogo-app')->plainTextToken;

        // Start conversation linked to booking
        $convResponse = $this->withToken($clientToken)
            ->postJson('/api/conversations', [
                'booking_id' => $booking->id,
            ]);

        $convResponse->assertStatus(201)
            ->assertJsonPath('data.client_id', $client->id)
            ->assertJsonPath('data.photographer_id', $photographer->id);

        $conversationId = $convResponse->json('data.id');

        // Re-requesting same conversation returns 200 and reuses ID
        $this->withToken($clientToken)
            ->postJson('/api/conversations', [
                'booking_id' => $booking->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.id', $conversationId);

        // Client sends text message & image attachment
        $msg1Id = $this->withToken($clientToken)
            ->postJson("/api/conversations/{$conversationId}/messages", [
                'body' => 'Halo kak, lokasi temu di lobi ya.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.body', 'Halo kak, lokasi temu di lobi ya.')
            ->json('data.id');

        $this->withToken($clientToken)
            ->post("/api/conversations/{$conversationId}/messages", [
                'attachment' => UploadedFile::fake()->image('map.png', 400, 400),
            ], ['Accept' => 'application/json'])
            ->assertStatus(201);

        Event::assertDispatchedTimes(MessageSent::class, 2);

        $this->app['auth']->forgetGuards();

        // Outsider cannot read or post in conversation
        $this->withToken($outsiderToken)
            ->getJson("/api/conversations/{$conversationId}/messages")
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();

        // Photographer sees unread_count = 2
        $this->withToken($photographerToken)
            ->getJson('/api/conversations')
            ->assertStatus(200)
            ->assertJsonPath('data.0.unread_count', 2)
            ->assertJsonPath('data.0.latest_message.sender_id', $client->id);

        // Photographer fetches incremental messages after_id = msg1Id and marks as read
        $this->withToken($photographerToken)
            ->getJson("/api/conversations/{$conversationId}/messages?after_id={$msg1Id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Unread count becomes 0 after reading
        $this->withToken($photographerToken)
            ->getJson('/api/conversations')
            ->assertStatus(200)
            ->assertJsonPath('data.0.unread_count', 0);
    }
}
