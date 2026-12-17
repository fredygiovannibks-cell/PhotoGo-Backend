<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PhotographerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $category = trim((string) $request->query('category', ''));

        $query = DB::table('Photographer_Profiles as pp')
            ->join('Users as u', 'pp.id_user', '=', 'u.id_user')
            ->leftJoin('Packages as pk', 'pp.id_profile', '=', 'pk.id_profile')
            ->select(
                'pp.id_profile',
                'pp.id_user',
                'u.name',
                'pp.bio',
                'pp.city',
                'pp.rating',
                'pp.total_reviews',
                'pp.experience_years',
                DB::raw('COALESCE(MIN(pk.price), 0) as min_price'),
                DB::raw('GROUP_CONCAT(DISTINCT pk.package_name SEPARATOR ", ") as package_names')
            )
            ->groupBy(
                'pp.id_profile',
                'pp.id_user',
                'u.name',
                'pp.bio',
                'pp.city',
                'pp.rating',
                'pp.total_reviews',
                'pp.experience_years'
            );

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('u.name', 'like', "%{$search}%")
                    ->orWhere('pp.city', 'like', "%{$search}%")
                    ->orWhere('pp.bio', 'like', "%{$search}%");
            });
        }

        if ($category !== '' && strtolower($category) !== 'semua') {
            $query->where(function ($q) use ($category) {
                $q->where('pp.bio', 'like', "%{$category}%")
                    ->orWhere('pk.package_name', 'like', "%{$category}%");
            });
        }

        $photographers = $query->orderByDesc('pp.rating')->get();

        $profileIds = $photographers->pluck('id_profile');
        $photosByProfile = DB::table('Portfolios')
            ->whereIn('id_profile', $profileIds)
            ->orderByDesc('id_portfolio')
            ->get()
            ->groupBy('id_profile');

        $data = $photographers->map(function ($item) use ($photosByProfile) {
            $photos = collect($photosByProfile->get($item->id_profile, []))
                ->pluck('image_url')
                ->filter()
                ->take(3)
                ->values();

            return [
                'id_profile' => $item->id_profile,
                'name' => $item->name,
                'specialty' => $item->package_names ?: ($item->bio ?: 'Fotografer Profesional'),
                'category' => $item->package_names ?: ($item->bio ?: ''),
                'city' => $item->city ?? 'Bengkalis',
                'rating' => (float) ($item->rating ?? 0),
                'review_count' => (int) ($item->total_reviews ?? 0),
                'price_per_hour' => (int) ($item->min_price ?? 0),
                'is_verified' => true,
                'photos' => $photos,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $profile = DB::table('Photographer_Profiles as pp')
            ->join('Users as u', 'pp.id_user', '=', 'u.id_user')
            ->where('pp.id_profile', $id)
            ->select(
                'pp.id_profile',
                'pp.id_user',
                'u.name',
                'u.email',
                'pp.bio',
                'pp.city',
                'pp.rating',
                'pp.total_reviews',
                'pp.experience_years'
            )
            ->first();

        if (!$profile) {
            return response()->json([
                'success' => false,
                'message' => 'Data fotografer tidak ditemukan',
            ], 404);
        }

        $packages = DB::table('Packages')
            ->where('id_profile', $id)
            ->orderBy('price')
            ->get();

        $portfolios = DB::table('Portfolios')
            ->where('id_profile', $id)
            ->orderByDesc('id_portfolio')
            ->get();

        $minPrice = $packages->min('price') ?? 0;

        return response()->json([
            'success' => true,
            'data' => [
                'id_profile' => (int) $profile->id_profile,
                'name' => $profile->name,
                'city' => $profile->city ?? 'Bengkalis',
                'bio' => $profile->bio ?? '',
                'rating' => (float) ($profile->rating ?? 0),
                'review_count' => (int) ($profile->total_reviews ?? 0),
                'experience_years' => (int) ($profile->experience_years ?? 0),
                'price_per_hour' => (int) $minPrice,
                'packages' => $packages,
                'portfolios' => $portfolios,
            ],
        ]);
    }

    public function showProfile(Request $request): JsonResponse
    {
        $profileId = $request->query('profile_id');
        if (!$profileId) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter profile_id wajib diisi',
            ], 422);
        }

        $profile = DB::table('Photographer_Profiles as pp')
            ->join('Users as u', 'pp.id_user', '=', 'u.id_user')
            ->where('pp.id_profile', $profileId)
            ->select(
                'pp.id_profile',
                'pp.id_user',
                'u.name',
                'u.email',
                'pp.bio',
                'pp.city',
                'pp.rating',
                'pp.total_reviews',
                'pp.experience_years',
                'pp.created_at'
            )
            ->first();

        if (!$profile) {
            return response()->json([
                'success' => false,
                'message' => 'Profil fotografer tidak ditemukan',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $profile,
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'profile_id' => 'required|integer|exists:Photographer_Profiles,id_profile',
            'bio' => 'nullable|string',
            'city' => 'required|string|max:100',
            'experience_years' => 'nullable|integer|min:0',
        ]);

        DB::table('Photographer_Profiles')
            ->where('id_profile', $validated['profile_id'])
            ->update([
                'bio' => $validated['bio'] ?? null,
                'city' => $validated['city'],
                'experience_years' => $validated['experience_years'] ?? 0,
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Profil fotografer berhasil diperbarui',
        ]);
    }

    public function indexPackages(Request $request): JsonResponse
    {
        $profileId = $request->query('profile_id');
        if (!$profileId) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter profile_id wajib diisi',
            ], 422);
        }

        $packages = DB::table('Packages')
            ->where('id_profile', $profileId)
            ->orderByDesc('id_package')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $packages,
        ]);
    }

    public function storePackage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_profile' => 'required|integer|exists:Photographer_Profiles,id_profile',
            'package_name' => 'required|string|max:150',
            'price' => 'required|numeric|min:0',
            'duration_hours' => 'required|numeric|min:0.1',
            'description' => 'nullable|string',
        ]);

        $id = DB::table('Packages')->insertGetId([
            'id_profile' => $validated['id_profile'],
            'package_name' => $validated['package_name'],
            'price' => $validated['price'],
            'duration_hours' => $validated['duration_hours'],
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Paket berhasil ditambahkan',
            'id_package' => $id,
        ], 201);
    }

    public function updatePackage(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'package_name' => 'required|string|max:150',
            'price' => 'required|numeric|min:0',
            'duration_hours' => 'required|numeric|min:0.1',
            'description' => 'nullable|string',
        ]);

        $updated = DB::table('Packages')
            ->where('id_package', $id)
            ->update([
                'package_name' => $validated['package_name'],
                'price' => $validated['price'],
                'duration_hours' => $validated['duration_hours'],
                'description' => $validated['description'] ?? null,
            ]);

        if (!$updated) {
            return response()->json([
                'success' => false,
                'message' => 'Paket tidak ditemukan',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Paket berhasil diperbarui',
        ]);
    }

    public function destroyPackage(int $id): JsonResponse
    {
        $exists = DB::table('Packages')
            ->where('id_package', $id)
            ->exists();

        if (!$exists) {
            return response()->json([
                'success' => false,
                'message' => 'Paket tidak ditemukan',
            ], 404);
        }

        $hasBookings = DB::table('Bookings')
            ->where('id_package', $id)
            ->exists();

        if ($hasBookings) {
            return response()->json([
                'success' => false,
                'message' => 'Paket tidak bisa dihapus karena sudah memiliki riwayat booking',
            ], 409);
        }

        DB::table('Packages')
            ->where('id_package', $id)
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Paket berhasil dihapus',
        ]);
    }

    public function indexPortfolios(Request $request): JsonResponse
    {
        $profileId = $request->query('profile_id');
        if (!$profileId) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter profile_id wajib diisi',
            ], 422);
        }

        $portfolios = DB::table('Portfolios')
            ->where('id_profile', $profileId)
            ->orderByDesc('id_portfolio')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $portfolios,
        ]);
    }

    public function storePortfolios(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_profile' => 'required|integer|exists:Photographer_Profiles,id_profile',
            'title' => 'required|string|max:150',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'image_url' => 'nullable|string',
            'category' => 'nullable|string|max:60',
            'description' => 'nullable|string',
        ]);

        $imageUrl = $validated['image_url'] ?? '';
        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('portfolios', 'public');
            $imageUrl = url('storage/' . $path);
        }

        $id = DB::table('Portfolios')->insertGetId([
            'id_profile' => $validated['id_profile'],
            'title' => $validated['title'],
            'image_url' => $imageUrl,
            'category' => $validated['category'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Portofolio berhasil ditambahkan',
            'id_portfolio' => $id,
            'image_url' => $imageUrl,
        ], 201);
    }

    public function updatePortfolios(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'image_url' => 'nullable|string',
            'category' => 'nullable|string|max:60',
            'description' => 'nullable|string',
        ]);

        $existing = DB::table('Portfolios')->where('id_portfolio', $id)->first();
        if (!$existing) {
            return response()->json([
                'success' => false,
                'message' => 'Portofolio tidak ditemukan',
            ], 404);
        }

        $imageUrl = $validated['image_url'] ?? ($existing->image_url ?? '');
        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('portfolios', 'public');
            $imageUrl = url('storage/' . $path);
        }

        DB::table('Portfolios')
            ->where('id_portfolio', $id)
            ->update([
                'title' => $validated['title'],
                'image_url' => $imageUrl,
                'category' => $validated['category'] ?? null,
                'description' => $validated['description'] ?? null,
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Portofolio berhasil diperbarui',
            'image_url' => $imageUrl,
        ]);
    }

    public function destroyPortfolios(int $id): JsonResponse
    {
        $deleted = DB::table('Portfolios')
            ->where('id_portfolio', $id)
            ->delete();

        if (!$deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Portofolio tidak ditemukan',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Portofolio berhasil dihapus',
        ]);
    }
}