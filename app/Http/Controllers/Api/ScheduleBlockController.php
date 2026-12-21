<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Photographer\StoreScheduleBlockRequest;
use Illuminate\Http\JsonResponse;

class ScheduleBlockController extends Controller
{
    /**
     * Create a manual schedule block for the authenticated photographer.
     */
    public function store(StoreScheduleBlockRequest $request): JsonResponse
    {
        $profile = $this->authenticatedPhotographerProfile($request);

        if (! $profile) {
            return $this->errorResponse('Profil fotografer tidak ditemukan.', 404);
        }

        $validated = $request->validated();

        $scheduleBlock = $profile->scheduleBlocks()->create([
            'start_at' => $validated['start_at'],
            'end_at' => $validated['end_at'],
            'reason' => $validated['reason'] ?? null,
        ]);

        return $this->successResponse($scheduleBlock, 'Blokir jadwal berhasil ditambahkan', 201);
    }
}
