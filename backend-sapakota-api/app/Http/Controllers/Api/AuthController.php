<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\FirebaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        private readonly FirebaseService $firebase,
    ) {}

    /**
     * POST /api/auth/firebase
     * Tukar ID token Firebase dengan token Sanctum.
     */
    public function firebaseLogin(Request $request): JsonResponse
    {
        // 1. Validasi input
        $validated = $request->validate([
            'id_token'    => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        // 2. Verifikasi token ke Firebase
        $firebaseUser = $this->firebase->verifyIdToken($validated['id_token']);

        if (! $firebaseUser) {
            return response()->json([
                'message' => 'Token Firebase tidak valid atau sudah kedaluwarsa.',
            ], 401);
        }

        if (blank($firebaseUser['email'])) {
            return response()->json([
                'message' => 'Akun Firebase tidak memiliki email.',
            ], 422);
        }

        // 3a. Cari user berdasarkan firebase_uid
        $user = User::query()
            ->where('firebase_uid', $firebaseUser['uid'])
            ->first();

        // 3b. Belum ada: cari berdasarkan email (akun yang dibuat admin/seeder)
        if (! $user) {
            $user = User::query()
                ->where('email', $firebaseUser['email'])
                ->first();

            if ($user) {
                if (! $firebaseUser['email_verified']) {
                    return response()->json([
                        'message' => 'Email ini sudah terdaftar. Verifikasi email Anda terlebih dahulu.',
                    ], 403);
                }

                if ($user->firebase_uid !== null) {
                    return response()->json([
                        'message' => 'Email ini sudah terhubung dengan akun lain.',
                    ], 409);
                }

                $user->firebase_uid = $firebaseUser['uid'];
                $user->save();
            }
        }

        // 3c. Tetap tidak ada: buat user baru sebagai warga
        if (! $user) {
            $user = User::create([
                'firebase_uid' => $firebaseUser['uid'],
                'email'        => $firebaseUser['email'],
                'nama_lengkap' => Str::limit(
                    $firebaseUser['name'] ?: Str::before($firebaseUser['email'], '@'),
                    100,
                    ''
                ),
            ]);

            // Ambil ulang dari database agar nilai default (role, status) ikut terbaca
            $user->refresh();
        }

        // 4. Tolak akun nonaktif
        if (! $user->isActive()) {
            return response()->json([
                'message' => 'Akun Anda dinonaktifkan. Hubungi admin.',
            ], 403);
        }

        // 5. Terbitkan token Sanctum
        $token = $user
            ->createToken($validated['device_name'] ?? 'flutter-app')
            ->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'data'    => [
                'token'          => $token,
                'token_type'     => 'Bearer',
                'email_verified' => $firebaseUser['email_verified'],
                'user'           => new UserResource($user),
            ],
        ]);
    }

    /**
     * POST /api/auth/logout
     * Cabut token yang sedang dipakai.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * GET /api/auth/me
     * Data user yang sedang login (dipakai splash screen untuk cek sesi).
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Data pengguna berhasil diambil.',
            'data'    => new UserResource($request->user()),
        ]);
    }
}