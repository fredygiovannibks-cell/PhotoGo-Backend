<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Photographer\StorePortfolioRequest;
use App\Models\Portfolio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PortfolioController extends Controller
{
    /**
     * List all portfolios owned by the authenticated photographer.
     */
    public function index(Request $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $portfolios = $profile->portfolios()->latest()->get();

        return $this->successResponse($portfolios, 'Daftar portofolio berhasil diambil', 200);
    }

    /**
     * Upload and store a new portfolio item for the authenticated photographer.
     */
    public function store(StorePortfolioRequest $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $validated = $request->validated();
        $path = $request->file('image')->store('portfolios', 'public');

        $portfolio = $profile->portfolios()->create([
            'title' => $validated['title'],
            'category' => $validated['category'] ?? null,
            'description' => $validated['description'] ?? null,
            'image_path' => $path,
            'image_url' => Storage::disk('public')->url($path),
        ]);

        return $this->successResponse($portfolio, 'Portofolio berhasil ditambahkan', 201);
    }

    /**
     * Delete a portfolio item and its stored image if owned by the photographer.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $portfolio = Portfolio::find($id);

        if (! $portfolio) {
            return $this->errorResponse('Portofolio tidak ditemukan.', 404);
        }

        if ($portfolio->photographer_profile_id !== $profile->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke portofolio ini.', 403);
        }

        if ($portfolio->image_path && Storage::disk('public')->exists($portfolio->image_path)) {
            Storage::disk('public')->delete($portfolio->image_path);
        }

        $portfolio->delete();

        return $this->successResponse(null, 'Portofolio berhasil dihapus', 200);
    }
}