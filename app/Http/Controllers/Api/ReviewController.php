<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Review\StoreReviewRequest;
use App\Models\Booking;
use App\Models\PhotographerProfile;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    /**
     * Submit a rating and review for a completed booking.
     */
    public function store(StoreReviewRequest $request, Booking $booking): JsonResponse
    {
        $client = $request->user();

        if ($booking->client_id !== $client->id) {
            return $this->errorResponse('Hanya client pemilik booking yang dapat memberikan ulasan.', 403);
        }

        $validated = $request->validated();

        return DB::transaction(function () use ($booking, $client, $validated): JsonResponse {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->first();

            if ($lockedBooking->status !== 'completed') {
                return $this->errorResponse('Ulasan hanya dapat diberikan setelah booking berstatus completed.', 409);
            }

            if (Review::where('booking_id', $lockedBooking->id)->exists()) {
                return $this->errorResponse('Booking ini sudah pernah diulas.', 409);
            }

            $profile = PhotographerProfile::query()
                ->whereKey($lockedBooking->photographer_profile_id)
                ->lockForUpdate()
                ->first();

            $review = Review::create([
                'booking_id' => $lockedBooking->id,
                'client_id' => $client->id,
                'photographer_profile_id' => $profile->id,
                'rating' => $validated['rating'],
                'comment' => $validated['comment'] ?? null,
            ]);

            $stats = Review::query()
                ->where('photographer_profile_id', $profile->id)
                ->selectRaw('COUNT(*) as review_count, COALESCE(AVG(rating), 0) as avg_rating')
                ->first();

            $profile->update([
                'review_count' => (int) $stats->review_count,
                'avg_rating' => round((float) $stats->avg_rating, 2),
            ]);

            return $this->successResponse([
                'review' => $review->load('client:id,name,avatar_url'),
                'avg_rating' => $profile->avg_rating,
                'review_count' => $profile->review_count,
            ], 'Ulasan berhasil disimpan', 201);
        });
    }

    /**
     * List paginated reviews for a verified and active photographer.
     */
    public function index(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $profile = PhotographerProfile::query()
            ->where('verification_status', 'verified')
            ->whereHas('user', fn (Builder $q) => $q->where('is_active', true))
            ->find($id);

        if (! $profile) {
            return $this->errorResponse('Fotografer tidak ditemukan.', 404);
        }

        $perPage = (int) ($validated['per_page'] ?? 15);
        $reviews = Review::query()
            ->where('photographer_profile_id', $profile->id)
            ->with('client:id,name,avatar_url')
            ->latest()
            ->paginate($perPage);

        return $this->paginatedResponse($reviews, 'Daftar ulasan berhasil diambil');
    }
}
