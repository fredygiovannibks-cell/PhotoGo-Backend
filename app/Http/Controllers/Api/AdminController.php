<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\ProcessPayoutRequest;
use App\Http\Requests\Api\Admin\VerifyPhotographerRequest;
use App\Models\Payout;
use App\Models\PhotographerProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    /**
     * List photographer profiles with optional verification status and search filters.
     */
    public function photographers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'verification_status' => ['nullable', 'string', 'in:pending,verified,rejected'],
            'q' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = PhotographerProfile::query()
            ->with('user:id,name,email,phone,avatar_url,is_active')
            ->latest();

        if (! empty($validated['verification_status'])) {
            $query->where('verification_status', $validated['verification_status']);
        }

        if (! empty($validated['q'])) {
            $search = trim($validated['q']);
            $query->where(function (Builder $sub) use ($search): void {
                $sub->where('city', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhereHas('user', function (Builder $u) use ($search): void {
                        $u->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $profiles = $query->paginate((int) ($validated['per_page'] ?? 15));

        return $this->paginatedResponse($profiles, 'Daftar fotografer berhasil diambil');
    }

    /**
     * Verify or reject a photographer profile.
     */
    public function verifyPhotographer(VerifyPhotographerRequest $request, PhotographerProfile $photographerProfile): JsonResponse
    {
        $validated = $request->validated();

        $photographerProfile->update([
            'verification_status' => $validated['status'],
            'rejection_reason' => $validated['status'] === 'rejected'
                ? ($validated['rejection_reason'] ?? null)
                : null,
        ]);

        return $this->successResponse(
            $photographerProfile->fresh()->load('user:id,name,email,phone,avatar_url,is_active'),
            'Status verifikasi fotografer berhasil diperbarui',
            200
        );
    }

    /**
     * List payout requests for admin review.
     */
    public function payouts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,approved,rejected,paid'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Payout::query()
            ->with('photographerProfile.user:id,name,email,phone')
            ->latest();

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $payouts = $query->paginate((int) ($validated['per_page'] ?? 15));

        return $this->paginatedResponse($payouts, 'Daftar pengajuan pencairan dana berhasil diambil');
    }

    /**
     * Approve, reject, or mark a payout request as paid.
     */
    public function processPayout(ProcessPayoutRequest $request, Payout $payout): JsonResponse
    {
        $validated = $request->validated();
        $action = $validated['action'];

        return DB::transaction(function () use ($payout, $validated, $action): JsonResponse {
            $lockedPayout = Payout::query()
                ->whereKey($payout->id)
                ->lockForUpdate()
                ->first();

            $profile = PhotographerProfile::query()
                ->whereKey($lockedPayout->photographer_profile_id)
                ->lockForUpdate()
                ->first();

            if ($action === 'approve') {
                if ($lockedPayout->status !== 'pending') {
                    return $this->errorResponse('Hanya pengajuan berstatus pending yang dapat disetujui.', 409);
                }

                $lockedPayout->update([
                    'status' => 'approved',
                    'admin_note' => $validated['admin_note'] ?? $lockedPayout->admin_note,
                ]);
            } elseif ($action === 'mark_paid') {
                if (! in_array($lockedPayout->status, ['pending', 'approved'], true)) {
                    return $this->errorResponse('Payout dengan status saat ini tidak dapat ditandai sudah dibayar.', 409);
                }

                $deductAmount = min((int) $lockedPayout->amount, (int) $profile->pending_payout);
                $profile->pending_payout -= $deductAmount;
                $profile->save();

                $lockedPayout->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                    'admin_note' => $validated['admin_note'] ?? $lockedPayout->admin_note,
                ]);
            } else {
                if (! in_array($lockedPayout->status, ['pending', 'approved'], true)) {
                    return $this->errorResponse('Payout dengan status saat ini tidak dapat ditolak.', 409);
                }

                $refundAmount = min((int) $lockedPayout->amount, (int) $profile->pending_payout);
                $profile->pending_payout -= $refundAmount;
                $profile->available_balance += $refundAmount;
                $profile->save();

                $lockedPayout->update([
                    'status' => 'rejected',
                    'admin_note' => $validated['admin_note'] ?? $lockedPayout->admin_note,
                ]);
            }

            return $this->successResponse(
                $lockedPayout->fresh()->load('photographerProfile.user:id,name,email,phone'),
                'Status pencairan dana berhasil diperbarui',
                200
            );
        });
    }
}
