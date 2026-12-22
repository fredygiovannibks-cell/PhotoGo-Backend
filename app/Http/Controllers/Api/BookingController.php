<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Booking\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Package;
use App\Models\PhotographerProfile;
use App\Models\ScheduleBlock;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    /**
     * List bookings scoped to the authenticated user's role.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:pending_payment,confirmed,in_progress,delivered,completed,cancelled,expired'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Booking::query()->with([
            'client:id,name,phone,avatar_url',
            'photographerProfile.user:id,name,avatar_url',
            'package:id,title,price,duration_minutes',
        ]);

        if ($user->role === 'client') {
            $query->where('client_id', $user->id);
        } elseif ($user->role === 'photographer') {
            $profile = $user->photographerProfile;
            if (! $profile) {
                return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
            }

            $query->where('photographer_profile_id', $profile->id);
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $perPage = (int) ($validated['per_page'] ?? 15);
        $bookings = $query->latest()->paginate($perPage);

        return $this->paginatedResponse($bookings, 'Daftar booking berhasil diambil');
    }

    /**
     * Create a new booking with pessimistic locking and schedule conflict checks.
     */
    public function store(StoreBookingRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $client = $request->user();

        return DB::transaction(function () use ($validated, $client): JsonResponse {
            $photographer = PhotographerProfile::query()
                ->whereKey($validated['photographer_profile_id'])
                ->lockForUpdate()
                ->first();

            if (! $photographer) {
                return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
            }

            $photographerUserActive = User::query()
                ->whereKey($photographer->user_id)
                ->where('is_active', true)
                ->exists();

            if ($photographer->verification_status !== 'verified' || ! $photographerUserActive) {
                return $this->errorResponse('Fotografer belum terverifikasi atau tidak aktif.', 422);
            }

            $package = Package::query()
                ->whereKey($validated['package_id'])
                ->where('photographer_profile_id', $photographer->id)
                ->where('is_active', true)
                ->first();

            if (! $package) {
                return $this->errorResponse('Paket tidak ditemukan atau tidak aktif untuk fotografer ini.', 422);
            }

            $scheduledAt = Carbon::parse($validated['scheduled_at']);
            $endAt = $scheduledAt->copy()->addMinutes($package->duration_minutes);

            $hasBookingConflict = Booking::query()
                ->where('photographer_profile_id', $photographer->id)
                ->whereIn('status', Booking::ACTIVE_STATUSES)
                ->where('scheduled_at', '<', $endAt)
                ->where('end_at', '>', $scheduledAt)
                ->exists();

            $hasScheduleBlockConflict = ScheduleBlock::query()
                ->where('photographer_profile_id', $photographer->id)
                ->where('start_at', '<', $endAt)
                ->where('end_at', '>', $scheduledAt)
                ->exists();

            if ($hasBookingConflict || $hasScheduleBlockConflict) {
                return $this->errorResponse(
                    'Jadwal tidak tersedia karena bentrok dengan pemesanan lain atau blokir jadwal fotografer.',
                    409
                );
            }

            $packagePrice = (int) $package->price;
            $serviceFee = 15000;
            $discount = 0;

            $promoCode = strtoupper(trim((string) ($validated['promo_code'] ?? '')));
            if ($promoCode === 'WISUDAGO') {
                $discount = 50000;
            }

            $finalTotal = max(0, $packagePrice + $serviceFee - $discount);

            $booking = Booking::create([
                'booking_code' => $this->generateUniqueBookingCode(),
                'client_id' => $client->id,
                'photographer_profile_id' => $photographer->id,
                'package_id' => $package->id,
                'scheduled_at' => $scheduledAt,
                'end_at' => $endAt,
                'location_address' => $validated['location_address'] ?? null,
                'total_amount' => $finalTotal,
                'status' => 'pending_payment',
            ]);

            $booking->load([
                'package:id,title,price,duration_minutes,max_photos',
                'photographerProfile.user:id,name,avatar_url',
            ]);

            return $this->successResponse($booking, 'Booking berhasil dibuat', 201);
        });
    }

    /**
     * Show booking detail if authorized.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $booking = Booking::query()
            ->with([
                'client:id,name,email,phone,avatar_url',
                'photographerProfile.user:id,name,email,phone,avatar_url',
                'package',
                'payments',
                'review',
            ])
            ->find($id);

        if (! $booking) {
            return $this->errorResponse('Booking tidak ditemukan.', 404);
        }

        if (! $booking->isAccessibleBy($request->user())) {
            return $this->errorResponse('Anda tidak memiliki akses ke booking ini.', 403);
        }

        return $this->successResponse($booking, 'Detail booking berhasil diambil', 200);
    }

    /**
     * Cancel an eligible booking by its client, photographer, or admin.
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $booking = Booking::find($id);

        if (! $booking) {
            return $this->errorResponse('Booking tidak ditemukan.', 404);
        }

        if (! $booking->isAccessibleBy($request->user())) {
            return $this->errorResponse('Anda tidak memiliki akses untuk membatalkan booking ini.', 403);
        }

        if (! in_array($booking->status, Booking::CANCELLABLE_STATUSES, true)) {
            return $this->errorResponse('Booking dengan status saat ini tidak dapat dibatalkan.', 409);
        }

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:500'],
            'cancel_reason' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = $validated['rejection_reason']
            ?? $validated['cancel_reason']
            ?? $validated['reason']
            ?? null;

        return DB::transaction(function () use ($id, $reason): JsonResponse {
            $lockedBooking = Booking::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->first();

            if (! $lockedBooking) {
                return $this->errorResponse('Booking tidak ditemukan.', 404);
            }

            if (! in_array($lockedBooking->status, Booking::CANCELLABLE_STATUSES, true)) {
                return $this->errorResponse('Booking dengan status saat ini tidak dapat dibatalkan.', 409);
            }

            if ($lockedBooking->status === 'confirmed') {
                $profile = PhotographerProfile::query()
                    ->whereKey($lockedBooking->photographer_profile_id)
                    ->lockForUpdate()
                    ->first();

                if ($profile) {
                    $refundAmount = min((int) $profile->held_balance, (int) $lockedBooking->total_amount);
                    if ($refundAmount > 0) {
                        $profile->decrement('held_balance', $refundAmount);
                    }
                }

                $lockedBooking->payments()
                    ->where('status', 'paid')
                    ->lockForUpdate()
                    ->update(['status' => 'refunded']);
            }

            $updateData = ['status' => 'cancelled'];
            if (! blank($reason)) {
                $updateData['rejection_reason'] = trim((string) $reason);
            }

            $lockedBooking->update($updateData);

            return $this->successResponse($lockedBooking->fresh(), 'Booking berhasil dibatalkan', 200);
        });
    }

    /**
     * Generate a unique human-readable booking code.
     */
    private function generateUniqueBookingCode(): string
    {
        do {
            $code = 'PG-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (Booking::where('booking_code', $code)->exists());

        return $code;
    }
}