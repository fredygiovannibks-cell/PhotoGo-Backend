<?php

namespace Tests\Feature\Api;

use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayoutAndAdminApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_cannot_access_admin_endpoints(): void
    {
        $photographer = User::factory()->create(['role' => 'photographer']);
        PhotographerProfile::create(['user_id' => $photographer->id]);
        $token = $photographer->createToken('photogo-app')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/admin/photographers')
            ->assertStatus(403);

        $this->withToken($token)
            ->getJson('/api/admin/payouts')
            ->assertStatus(403);
    }

    public function test_admin_can_verify_and_reject_photographers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $adminToken = $admin->createToken('photogo-app')->plainTextToken;

        $pUser1 = User::factory()->create(['role' => 'photographer']);
        $profile1 = PhotographerProfile::create(['user_id' => $pUser1->id, 'verification_status' => 'pending']);

        $pUser2 = User::factory()->create(['role' => 'photographer']);
        $profile2 = PhotographerProfile::create(['user_id' => $pUser2->id, 'verification_status' => 'pending']);

        $this->withToken($adminToken)
            ->getJson('/api/admin/photographers?verification_status=pending')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $this->withToken($adminToken)
            ->postJson("/api/admin/photographers/{$profile1->id}/verify", [
                'status' => 'verified',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'verified');

        $this->withToken($adminToken)
            ->postJson("/api/admin/photographers/{$profile2->id}/verify", [
                'status' => 'rejected',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rejection_reason']);

        $this->withToken($adminToken)
            ->postJson("/api/admin/photographers/{$profile2->id}/verify", [
                'status' => 'rejected',
                'rejection_reason' => 'Portofolio belum lengkap',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Portofolio belum lengkap');
    }

    public function test_photographer_payout_and_admin_approve_paid_and_reject_flows(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $adminToken = $admin->createToken('photogo-app')->plainTextToken;

        $photographer = User::factory()->create(['role' => 'photographer']);
        $profile = PhotographerProfile::create([
            'user_id' => $photographer->id,
            'verification_status' => 'verified',
            'held_balance' => 300000,
            'available_balance' => 1000000,
            'pending_payout' => 0,
        ]);
        $photographerToken = $photographer->createToken('photogo-app')->plainTextToken;

        $this->withToken($photographerToken)
            ->getJson('/api/photographer/balance')
            ->assertStatus(200)
            ->assertJsonPath('data.available_balance', 1000000)
            ->assertJsonPath('data.held_balance', 300000);

        // Request exceeding available balance fails
        $this->withToken($photographerToken)
            ->postJson('/api/photographer/payouts', [
                'amount' => 1500000,
                'bank_name' => 'BCA',
                'account_number' => '1234567890',
                'account_holder' => 'Dito Studio',
            ])
            ->assertStatus(422);

        // Payout 1: 600,000 -> approve -> mark_paid
        $payout1Id = $this->withToken($photographerToken)
            ->postJson('/api/photographer/payouts', [
                'amount' => 600000,
                'bank_name' => 'BCA',
                'account_number' => '1234567890',
                'account_holder' => 'Dito Studio',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.balances.available_balance', 400000)
            ->assertJsonPath('data.balances.pending_payout', 600000)
            ->json('data.payout.id');

        // Payout 2: 300,000 -> reject (refunds available_balance)
        $payout2Id = $this->withToken($photographerToken)
            ->postJson('/api/photographer/payouts', [
                'amount' => 300000,
                'bank_name' => 'Mandiri',
                'account_number' => '0987654321',
                'account_holder' => 'Dito Studio',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.balances.available_balance', 100000)
            ->assertJsonPath('data.balances.pending_payout', 900000)
            ->json('data.payout.id');

        $this->withToken($photographerToken)
            ->getJson('/api/photographer/payouts')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $this->app['auth']->forgetGuards();

        $this->withToken($adminToken)
            ->postJson("/api/admin/payouts/{$payout1Id}/process", [
                'action' => 'approve',
                'admin_note' => 'Data rekening valid',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'approved');

        $this->withToken($adminToken)
            ->postJson("/api/admin/payouts/{$payout1Id}/process", [
                'action' => 'mark_paid',
                'admin_note' => 'Transfer berhasil',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'paid');

        $this->withToken($adminToken)
            ->postJson("/api/admin/payouts/{$payout2Id}/process", [
                'action' => 'reject',
                'admin_note' => 'Nomor rekening salah',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'rejected');

        $profile->refresh();
        $this->assertSame(400000, $profile->available_balance);
        $this->assertSame(0, $profile->pending_payout);
    }
}
