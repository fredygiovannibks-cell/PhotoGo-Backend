<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PhotographerDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $profileId = $request->query('profile_id');

        if (!$profileId) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter profile_id wajib diisi',
            ], 422);
        }

        $bookings = DB::table('Bookings as b')
            ->join('Packages as p', 'b.id_package', '=', 'p.id_package')
            ->join('Users as u', 'b.id_user', '=', 'u.id_user')
            ->leftJoin('Reviews as r', 'b.id_booking', '=', 'r.id_booking')
            ->where('p.id_profile', $profileId)
            ->select(
                'b.id_booking',
                'b.booking_date',
                'b.event_time',
                'b.location',
                'b.status',
                'b.total_price',
                'u.name as client_name',
                'p.package_name',
                'r.rating'
            )
            ->orderByDesc('b.id_booking')
            ->get();

        $pendingRequests = [];
        $upcomingSessions = [];
        $totalRevenue = 0.0;
        $sessionsToday = 0;
        $ratingSum = 0.0;
        $ratingCount = 0;

        $today = now()->toDateString();

        foreach ($bookings as $item) {
            $price = (float) $item->total_price;

            if ($item->status === 'pending') {
                $pendingRequests[] = $item;
            } elseif ($item->status === 'confirmed') {
                $upcomingSessions[] = $item;
                if ($item->booking_date === $today) {
                    $sessionsToday++;
                }
            } elseif ($item->status === 'completed') {
                $totalRevenue += $price;
                if (!is_null($item->rating)) {
                    $ratingSum += (float) $item->rating;
                    $ratingCount++;
                }
            }
        }

        $avgRating = $ratingCount > 0 ? round($ratingSum / $ratingCount, 1) : null;
        $isEmpty = count($pendingRequests) === 0
            && count($upcomingSessions) === 0
            && $totalRevenue == 0.0
            && $ratingCount === 0;

        return response()->json([
            'success' => true,
            'is_empty' => $isEmpty,
            'metrics' => [
                'revenue' => $totalRevenue,
                'sessions_today' => $sessionsToday,
                'active_balance' => $totalRevenue,
                'rating' => $avgRating,
                'review_count' => $ratingCount,
            ],
            'pending_requests' => $pendingRequests,
            'upcoming_sessions' => $upcomingSessions,
        ]);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,confirmed,completed,cancelled',
        ]);

        $updated = DB::table('Bookings')
            ->where('id_booking', $id)
            ->update([
                'status' => $validated['status'],
            ]);

        if (!$updated) {
            return response()->json([
                'success' => false,
                'message' => 'Data booking tidak ditemukan',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status booking berhasil diperbarui menjadi ' . $validated['status'],
        ]);
    }
}