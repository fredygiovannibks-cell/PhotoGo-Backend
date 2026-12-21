<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Delivery\StorePhotoDeliveryRequest;
use App\Models\Booking;
use App\Models\PhotoDelivery;
use App\Models\PhotographerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PhotoDeliveryController extends Controller
{
    /**
     * Transition a confirmed booking into in_progress when the photo session starts.
     */
    public function start(Request $request, Booking $booking): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile || $booking->photographer_profile_id !== $profile->id) {
            return $this->errorResponse('Anda tidak memiliki akses untuk memulai sesi booking ini.', 403);
        }

        return DB::transaction(function () use ($booking): JsonResponse {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->first();

            if ($lockedBooking->status !== 'confirmed') {
                return $this->errorResponse('Booking hanya dapat dimulai dari status confirmed.', 409);
            }

            $lockedBooking->update(['status' => 'in_progress']);

            return $this->successResponse($lockedBooking->fresh(), 'Sesi pemotretan dimulai', 200);
        });
    }

    /**
     * Upload one or more delivered photos for a booking.
     */
    public function store(StorePhotoDeliveryRequest $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile || $booking->photographer_profile_id !== $profile->id) {
            return $this->errorResponse('Anda tidak memiliki akses untuk mengunggah hasil foto booking ini.', 403);
        }

        $validated = $request->validated();

        /** @var list<UploadedFile> $files */
        $files = [];
        if ($request->hasFile('photos')) {
            $files = array_merge($files, $request->file('photos'));
        }
        if ($request->hasFile('photo')) {
            $files[] = $request->file('photo');
        }

        return DB::transaction(function () use ($booking, $user, $files, $validated): JsonResponse {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->first();

            if (! in_array($lockedBooking->status, ['confirmed', 'in_progress'], true)) {
                return $this->errorResponse(
                    'Pengiriman foto hanya dapat dilakukan ketika booking berstatus confirmed atau in_progress.',
                    409
                );
            }

            $deliveries = [];
            foreach ($files as $file) {
                $path = $file->store("deliveries/{$lockedBooking->id}", 'public');

                $deliveries[] = PhotoDelivery::create([
                    'booking_id' => $lockedBooking->id,
                    'uploaded_by' => $user->id,
                    'file_path' => $path,
                    'file_url' => Storage::disk('public')->url($path),
                    'caption' => $validated['caption'] ?? null,
                ]);
            }

            $lockedBooking->update(['status' => 'delivered']);

            return $this->successResponse([
                'booking' => $lockedBooking->fresh(),
                'deliveries' => $deliveries,
            ], 'Hasil foto berhasil dikirim', 201);
        });
    }

    /**
     * List photo deliveries for an authorized client, photographer, or admin.
     */
    public function index(Request $request, Booking $booking): JsonResponse
    {
        if (! $booking->isAccessibleBy($request->user())) {
            return $this->errorResponse('Anda tidak memiliki akses ke galeri pengiriman booking ini.', 403);
        }

        $deliveries = $booking->photoDeliveries()->latest()->get();

        return $this->successResponse([
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'booking_status' => $booking->status,
            'deliveries' => $deliveries,
        ], 'Daftar hasil foto berhasil diambil', 200);
    }

    /**
     * Mark a delivered booking as completed and release held funds to available balance.
     */
    public function complete(Request $request, Booking $booking): JsonResponse
    {
        if ($booking->client_id !== $request->user()->id) {
            return $this->errorResponse('Hanya client pemilik booking yang dapat menyelesaikan pesanan ini.', 403);
        }

        return DB::transaction(function () use ($booking): JsonResponse {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->first();

            if ($lockedBooking->status !== 'delivered') {
                return $this->errorResponse('Booking hanya dapat diselesaikan ketika berstatus delivered.', 409);
            }

            $profile = PhotographerProfile::query()
                ->whereKey($lockedBooking->photographer_profile_id)
                ->lockForUpdate()
                ->first();

            $releaseAmount = min((int) $lockedBooking->total_amount, (int) $profile->held_balance);

            $profile->held_balance -= $releaseAmount;
            $profile->available_balance += $releaseAmount;
            $profile->save();

            $lockedBooking->update(['status' => 'completed']);

            return $this->successResponse([
                'booking' => $lockedBooking->fresh(),
                'released_amount' => $releaseAmount,
            ], 'Booking berhasil diselesaikan', 200);
        });
    }
}
