<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:120',
            'email'    => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'role'     => 'required|in:client,photographer,admin',
            'phone'    => 'nullable|string|max:25',
        ]);

        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name'     => $data['name'],
                'email'    => $data['email'],
                'password' => Hash::make($data['password']),
                'role'     => $data['role'],
                'phone'    => $data['phone'] ?? null,
            ]);

            $userId = (int) ($user->id_user ?? $user->getKey());
            $profileId = null;

            if ($user->role === 'photographer') {
                $profileId = $this->ensurePhotographerProfile($userId);
            }

            $payloadUser = [
                'id_user'    => $userId,
                'user_id'    => $userId,
                'name'       => $user->name,
                'email'      => $user->email,
                'phone'      => $user->phone,
                'role'       => $user->role,
                'profile_id' => $profileId,
            ];

            return response()->json([
                'success'    => true,
                'message'    => 'Registrasi berhasil',
                'user_id'    => $userId,
                'user_name'  => $user->name,
                'role'       => $user->role,
                'profile_id' => $profileId,
                'user'       => $payloadUser,
                'data'       => $payloadUser,
            ], 201);
        });
    }

    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau kata sandi salah',
            ], 401);
        }

        $userId = (int) ($user->id_user ?? $user->getKey());
        $profileId = null;

        if ($user->role === 'photographer') {
            $profileId = $this->ensurePhotographerProfile($userId);
        }

        $payloadUser = [
            'id_user'    => $userId,
            'user_id'    => $userId,
            'name'       => $user->name,
            'email'      => $user->email,
            'phone'      => $user->phone,
            'role'       => $user->role,
            'profile_id' => $profileId,
        ];

        return response()->json([
            'success'    => true,
            'message'    => 'Login berhasil',
            'user_id'    => $userId,
            'user_name'  => $user->name,
            'role'       => $user->role,
            'profile_id' => $profileId,
            'user'       => $payloadUser,
            'data'       => $payloadUser,
        ], 200);
    }

    private function ensurePhotographerProfile(int $userId): int
    {
        $existing = DB::table('photographer_profiles')
            ->where('id_user', $userId)
            ->first();

        if ($existing) {
            return (int) ($existing->id_profile ?? $existing->id);
        }

        return (int) DB::table('photographer_profiles')->insertGetId([
            'id_user'          => $userId,
            'bio'              => 'Fotografer baru di PhotoGo.',
            'city'             => 'Bengkalis',
            'rating'           => 0.0,
            'total_reviews'    => 0,
            'experience_years' => 0,
        ]);
    }
}