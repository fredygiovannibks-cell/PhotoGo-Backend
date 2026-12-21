<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Requests\Api\Auth\RegisterRequest;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Register a new user and return a Sanctum access token.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = DB::transaction(function () use ($validated): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'],
                'phone' => $validated['phone'] ?? null,
                'is_active' => true,
            ]);

            $photographerProfile = null;

            if ($user->role === 'photographer') {
                $photographerProfile = PhotographerProfile::create([
                    'user_id' => $user->id,
                    'verification_status' => 'pending',
                    'avg_rating' => 0,
                    'review_count' => 0,
                    'held_balance' => 0,
                    'available_balance' => 0,
                    'pending_payout' => 0,
                ]);
            }

            $token = $user->createToken('photogo-app')->plainTextToken;
            $user->setRelation('photographerProfile', $photographerProfile);

            return [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => $user,
                'photographer_profile' => $photographerProfile,
            ];
        });

        return $this->successResponse($result, 'Registrasi berhasil', 201);
    }

    /**
     * Authenticate an active user and return a Sanctum access token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::with('photographerProfile')
            ->where('email', $validated['email'])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return $this->errorResponse('Email atau password salah.', 401);
        }

        if (! $user->is_active) {
            return $this->errorResponse('Akun Anda tidak aktif.', 403);
        }

        $token = $user->createToken('photogo-app')->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $user,
            'verification_status' => $user->photographerProfile?->verification_status,
            'photographer_profile' => $user->photographerProfile,
        ], 'Login berhasil', 200);
    }

    /**
     * Get the currently authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('photographerProfile');

        return $this->successResponse($user, 'Profil pengguna berhasil diambil', 200);
    }

    /**
     * Revoke the current access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return $this->successResponse(null, 'Logout berhasil', 200);
    }
}
