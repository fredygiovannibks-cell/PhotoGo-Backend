<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Photographer\IndexPhotographersRequest;
use App\Models\Booking;
use App\Models\PhotographerProfile;
use App\Models\ScheduleBlock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PhotographerController extends Controller
{
    /**
     * List verified and active photographers with search, filters, sorting, and pagination.
     */
    public function index(IndexPhotographersRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $query = PhotographerProfile::query()
            ->where('verification_status', 'verified')
            ->whereHas('user', fn (Builder $q) => $q->where('is_active', true))
            ->with([
                'user:id,name,avatar_url',
                'packages' => fn ($q) => $q->where('is_active', true)->orderBy('price'),
                'portfolios' => fn ($q) => $q->latest(),
            ])
            ->withMin(
                ['packages as min_price' => fn (Builder $q) => $q->where('is_active', true)],
                'price'
            );

        if (! empty($validated['q'])) {
            $search = trim($validated['q']);
            $query->where(function (Builder $sub) use ($search): void {
                $sub->where('bio', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        if (! empty($validated['category'])) {
            $category = mb_strtolower(trim($validated['category']));
            $query->whereRaw('LOWER(category) = ?', [$category]);
        }

        if (isset($validated['min_price']) || isset($validated['max_price'])) {
            $minPrice = $validated['min_price'] ?? null;
            $maxPrice = $validated['max_price'] ?? null;

            $query->whereHas('packages', function (Builder $pkg) use ($minPrice, $maxPrice): void {
                $pkg->where('is_active', true);

                if ($minPrice !== null) {
                    $pkg->where('price', '>=', (int) $minPrice);
                }

                if ($maxPrice !== null) {
                    $pkg->where('price', '<=', (int) $maxPrice);
                }
            });
        }

        if (isset($validated['min_rating'])) {
            $query->where('avg_rating', '>=', (float) $validated['min_rating']);
        }

        if (! empty($validated['date']) && ! empty($validated['start_time']) && ! empty($validated['end_time'])) {
            $startAt = Carbon::parse($validated['date'].' '.$validated['start_time']);
            $endAt = Carbon::parse($validated['date'].' '.$validated['end_time']);

            $query->whereDoesntHave('bookings', function (Builder $booking) use ($startAt, $endAt): void {
                $booking->whereIn('status', Booking::ACTIVE_STATUSES)
                    ->where('scheduled_at', '<', $endAt)
                    ->where('end_at', '>', $startAt);
            });

            $query->whereDoesntHave('scheduleBlocks', function (Builder $block) use ($startAt, $endAt): void {
                $block->where('start_at', '<', $endAt)
                    ->where('end_at', '>', $startAt);
            });
        }

        $sort = $validated['sort'] ?? 'rating_desc';
        match ($sort) {
            'price_asc' => $query->orderByRaw('CASE WHEN min_price IS NULL THEN 1 ELSE 0 END ASC, min_price ASC'),
            'price_desc' => $query->orderByRaw('CASE WHEN min_price IS NULL THEN 1 ELSE 0 END ASC, min_price DESC'),
            'terbaru' => $query->orderByDesc('created_at'),
            default => $query->orderByDesc('avg_rating')->orderByDesc('review_count'),
        };

        $perPage = (int) ($validated['per_page'] ?? 15);
        $photographers = $query->paginate($perPage);

        return $this->paginatedResponse($photographers, 'Daftar fotografer berhasil diambil');
    }

    /**
     * Show detailed photographer profile including active packages, portfolios, and reviews.
     */
    public function show(int $id): JsonResponse
    {
        $profile = PhotographerProfile::query()
            ->where('verification_status', 'verified')
            ->whereHas('user', fn (Builder $q) => $q->where('is_active', true))
            ->with([
                'user:id,name,avatar_url',
                'packages' => fn ($q) => $q->where('is_active', true)->orderBy('price'),
                'portfolios' => fn ($q) => $q->latest(),
                'reviews' => fn ($q) => $q->with('client:id,name,avatar_url')->latest(),
            ])
            ->find($id);

        if (! $profile) {
            return $this->errorResponse('Fotografer tidak ditemukan.', 404);
        }

        return $this->successResponse($profile, 'Detail fotografer berhasil diambil', 200);
    }

    /**
     * Show occupied time slots for a photographer on a given date.
     */
    public function availability(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $profile = PhotographerProfile::query()
            ->where('verification_status', 'verified')
            ->whereHas('user', fn (Builder $q) => $q->where('is_active', true))
            ->find($id);

        if (! $profile) {
            return $this->errorResponse('Fotografer tidak ditemukan.', 404);
        }

        $dayStart = Carbon::parse($validated['date'])->startOfDay();
        $dayEnd = Carbon::parse($validated['date'])->endOfDay();

        $bookedSlots = Booking::query()
            ->where('photographer_profile_id', $profile->id)
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->where('scheduled_at', '<=', $dayEnd)
            ->where('end_at', '>=', $dayStart)
            ->orderBy('scheduled_at')
            ->get(['id', 'scheduled_at', 'end_at', 'status'])
            ->map(fn (Booking $booking): array => [
                'type' => 'booking',
                'start_at' => $booking->scheduled_at?->toIso8601String(),
                'end_at' => $booking->end_at?->toIso8601String(),
                'status' => $booking->status,
            ]);

        $blockedSlots = ScheduleBlock::query()
            ->where('photographer_profile_id', $profile->id)
            ->where('start_at', '<=', $dayEnd)
            ->where('end_at', '>=', $dayStart)
            ->orderBy('start_at')
            ->get(['id', 'start_at', 'end_at', 'reason'])
            ->map(fn (ScheduleBlock $block): array => [
                'type' => 'schedule_block',
                'start_at' => $block->start_at?->toIso8601String(),
                'end_at' => $block->end_at?->toIso8601String(),
                'reason' => $block->reason,
            ]);

        $unavailableSlots = $bookedSlots
            ->concat($blockedSlots)
            ->sortBy('start_at')
            ->values();

        return $this->successResponse([
            'photographer_profile_id' => $profile->id,
            'date' => $validated['date'],
            'booked_slots' => $bookedSlots->values(),
            'blocked_slots' => $blockedSlots->values(),
            'unavailable_slots' => $unavailableSlots,
        ], 'Ketersediaan jadwal berhasil diambil', 200);
    }

    /**
     * Get dashboard metrics, pending requests, and upcoming sessions for the photographer.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $totalRevenue = Booking::query()
            ->where('photographer_profile_id', $profile->id)
            ->whereIn('status', ['confirmed', 'in_progress', 'delivered', 'completed'])
            ->sum('total_amount');

        $metrics = [
            'revenue' => (float) $totalRevenue,
            'active_balance' => (float) $profile->available_balance,
            'rating' => (float) $profile->avg_rating,
            'review_count' => (int) $profile->review_count,
        ];

        $pendingRequests = Booking::query()
            ->where('photographer_profile_id', $profile->id)
            ->where('status', 'pending_payment')
            ->with(['client:id,name,avatar_url', 'package:id,title,price'])
            ->latest()
            ->get()
            ->map(fn (Booking $b): array => [
                'id' => $b->id,
                'id_booking' => $b->id,
                'booking_code' => $b->booking_code,
                'client_name' => $b->client?->name ?? 'Klien',
                'package_name' => $b->package?->title ?? 'Sesi Pemotretan',
                'booking_date' => $b->scheduled_at?->format('Y-m-d') ?? '',
                'event_date' => $b->scheduled_at?->format('Y-m-d') ?? '',
                'event_time' => $b->scheduled_at?->format('H:i') ?? '',
                'time_slot' => $b->scheduled_at?->format('H:i') ?? '',
                'total_price' => (float) $b->total_amount,
                'location' => $b->location_address ?? 'Bengkalis',
                'status' => $b->status,
            ]);

        $upcomingSessions = Booking::query()
            ->where('photographer_profile_id', $profile->id)
            ->whereIn('status', ['confirmed', 'in_progress', 'delivered'])
            ->with(['client:id,name,avatar_url', 'package:id,title,price'])
            ->orderBy('scheduled_at')
            ->get()
            ->map(fn (Booking $b): array => [
                'id' => $b->id,
                'id_booking' => $b->id,
                'booking_code' => $b->booking_code,
                'client_name' => $b->client?->name ?? 'Klien',
                'package_name' => $b->package?->title ?? 'Sesi Pemotretan',
                'booking_date' => $b->scheduled_at?->format('Y-m-d') ?? '',
                'event_date' => $b->scheduled_at?->format('Y-m-d') ?? '',
                'event_time' => $b->scheduled_at?->format('H:i') ?? '',
                'time_slot' => $b->scheduled_at?->format('H:i') ?? '',
                'total_price' => (float) $b->total_amount,
                'location' => $b->location_address ?? 'Bengkalis',
                'status' => $b->status,
            ]);

        return $this->successResponse([
            'metrics' => $metrics,
            'pending_requests' => $pendingRequests->values(),
            'upcoming_sessions' => $upcomingSessions->values(),
        ], 'Dashboard fotografer berhasil diambil', 200);
    }

    /**
     * Update booking status (accept -> confirmed or reject -> cancelled) by the photographer.
     */
    public function updateBookingStatus(Request $request, int $id): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:confirmed,cancelled,in_progress,delivered,completed'],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
            'cancel_reason' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $booking = Booking::query()
            ->whereKey($id)
            ->where('photographer_profile_id', $profile->id)
            ->first();

        if (! $booking) {
            return $this->errorResponse('Pesanan tidak ditemukan untuk profil fotografer ini.', 404);
        }

        $reason = $validated['rejection_reason']
            ?? $validated['cancel_reason']
            ?? $validated['reason']
            ?? null;

        $updateData = [
            'status' => $validated['status'],
        ];

        if ($validated['status'] === 'cancelled') {
            $updateData['rejection_reason'] = ! blank($reason)
                ? trim((string) $reason)
                : null;
        } elseif ($validated['status'] === 'confirmed') {
            $updateData['rejection_reason'] = null;
        }

        $booking->update($updateData);

        return $this->successResponse(
            $booking->fresh(),
            'Status pesanan berhasil diperbarui',
            200
        );
    }

    /**
     * Get the authenticated photographer profile settings.
     */
    public function getProfile(Request $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $profile->load('user:id,name,email,phone,avatar_url');

        return $this->successResponse(
            $this->formatProfilePayload($profile),
            'Profil fotografer berhasil diambil',
            200
        );
    }

    /**
     * Update the authenticated photographer profile settings.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $validated = $request->validate([
            'bio' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'experience' => ['nullable', 'max:255'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:100'],
            'is_available' => ['nullable', 'boolean'],
        ]);

        $dataToUpdate = [];

        foreach (['bio', 'city', 'category'] as $field) {
            if (array_key_exists($field, $validated)) {
                $dataToUpdate[$field] = $validated[$field];
            }
        }

        if (array_key_exists('experience_years', $validated)) {
            $dataToUpdate['experience_years'] = $validated['experience_years'] !== null
                ? (int) $validated['experience_years']
                : null;
        } elseif (array_key_exists('experience', $validated)) {
            $rawExperience = $validated['experience'];
            if ($rawExperience === null || $rawExperience === '') {
                $dataToUpdate['experience_years'] = null;
            } else {
                $digits = preg_replace('/\D+/', '', (string) $rawExperience);
                $dataToUpdate['experience_years'] = $digits !== '' ? (int) $digits : 0;
            }
        }

        if (array_key_exists('is_available', $validated) && $validated['is_available'] !== null) {
            $dataToUpdate['is_available'] = (bool) $validated['is_available'];
        }

        if ($dataToUpdate !== []) {
            $profile->update($dataToUpdate);
        }

        $profile = $profile->fresh()->load('user:id,name,email,phone,avatar_url');

        return $this->successResponse(
            $this->formatProfilePayload($profile),
            'Informasi profil berhasil diperbarui',
            200
        );
    }

    /**
     * Resolve the photographer profile belonging to the authenticated user.
     */
    protected function authenticatedPhotographerProfile(Request $request): ?PhotographerProfile
    {
        return $request->user()?->photographerProfile;
    }

    /**
     * Format photographer profile response consistently for getProfile and updateProfile.
     *
     * @return array<string, mixed>
     */
    private function formatProfilePayload(PhotographerProfile $profile): array
    {
        return [
            'id_profile' => $profile->id,
            'profile_id' => $profile->id,
            'name' => $profile->user?->name ?? '',
            'email' => $profile->user?->email ?? '',
            'phone' => $profile->user?->phone ?? '',
            'city' => $profile->city ?? '',
            'bio' => $profile->bio ?? '',
            'category' => $profile->category ?? '',
            'experience' => $profile->experience_years !== null ? (string) $profile->experience_years : '',
            'experience_years' => $profile->experience_years ?? 0,
            'is_available' => (bool) ($profile->is_available ?? true),
            'verification_status' => $profile->verification_status,
        ];
    }
}