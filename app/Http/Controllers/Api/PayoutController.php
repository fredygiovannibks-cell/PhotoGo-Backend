<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Payout\StorePayoutRequest;
use App\Models\Payout;
use App\Models\PhotographerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayoutController extends Controller
{
    /**
     * Get the authenticated photographer's balances and verification status.
     */
    public function balance(Request $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        return $this->successResponse([
            'held_balance' => $profile->held_balance,
            'available_balance' => $profile->available_balance,
            'pending_payout' => $profile->pending_payout,
            'verification_status' => $profile->verification_status,
            'rejection_reason' => $profile->rejection_reason,
            'minimum_payout' => Payout::MINIMUM_AMOUNT,
        ], 'Informasi saldo berhasil diambil', 200);
    }

    /**
     * List payout withdrawal history for the authenticated photographer.
     */
    public function index(Request $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,approved,rejected,paid'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = $profile->payouts()->latest();

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $payouts = $query->paginate((int) ($validated['per_page'] ?? 15));

        return $this->paginatedResponse($payouts, 'Riwayat pencairan dana berhasil diambil');
    }

    /**
     * Request a new payout withdrawal from available balance.
     */
    public function store(StorePayoutRequest $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $validated = $request->validated();
        $amount = (int) $validated['amount'];

        return DB::transaction(function () use ($profile, $validated, $amount): JsonResponse {
            $lockedProfile = PhotographerProfile::query()
                ->whereKey($profile->id)
                ->lockForUpdate()
                ->first();

            if ($lockedProfile->available_balance < $amount) {
                return $this->errorResponse('Saldo tersedia tidak mencukupi untuk pencairan.', 422);
            }

            $lockedProfile->available_balance -= $amount;
            $lockedProfile->pending_payout += $amount;
            $lockedProfile->save();

            $payout = Payout::create([
                'photographer_profile_id' => $lockedProfile->id,
                'amount' => $amount,
                'bank_name' => $validated['bank_name'],
                'account_number' => $validated['account_number'],
                'account_holder' => $validated['account_holder'],
                'status' => 'pending',
            ]);

            return $this->successResponse([
                'payout' => $payout,
                'balances' => [
                    'held_balance' => $lockedProfile->held_balance,
                    'available_balance' => $lockedProfile->available_balance,
                    'pending_payout' => $lockedProfile->pending_payout,
                ],
            ], 'Pengajuan pencairan dana berhasil dibuat', 201);
        });
    }
}
