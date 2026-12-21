<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Photographer\StorePackageRequest;
use App\Http\Requests\Api\Photographer\UpdatePackageRequest;
use App\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PackageController extends Controller
{
    /**
     * List all packages owned by the authenticated photographer.
     */
    public function index(Request $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $packages = $profile->packages()->latest()->get();

        return $this->successResponse($packages, 'Daftar paket berhasil diambil', 200);
    }

    /**
     * Create a new service package for the authenticated photographer.
     */
    public function store(StorePackageRequest $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $validated = $request->validated();

        $package = $profile->packages()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'price' => $validated['price'],
            'duration_minutes' => $validated['duration_minutes'],
            'max_photos' => $validated['max_photos'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return $this->successResponse($package, 'Paket berhasil ditambahkan', 201);
    }

    /**
     * Update an existing package owned by the authenticated photographer.
     */
    public function update(UpdatePackageRequest $request, int $id): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $package = Package::find($id);

        if (! $package) {
            return $this->errorResponse('Paket tidak ditemukan.', 404);
        }

        if ($package->photographer_profile_id !== $profile->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke paket ini.', 403);
        }

        $package->update($request->validated());

        return $this->successResponse($package->fresh(), 'Paket berhasil diperbarui', 200);
    }

    /**
     * Delete a package if unused, or deactivate it when already referenced by bookings.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $package = Package::find($id);

        if (! $package) {
            return $this->errorResponse('Paket tidak ditemukan.', 404);
        }

        if ($package->photographer_profile_id !== $profile->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke paket ini.', 403);
        }

        if ($package->bookings()->exists()) {
            $package->update(['is_active' => false]);

            return $this->successResponse(
                $package->fresh(),
                'Paket dinonaktifkan karena sudah pernah digunakan pada booking',
                200
            );
        }

        $package->delete();

        return $this->successResponse(null, 'Paket berhasil dihapus', 200);
    }
}
