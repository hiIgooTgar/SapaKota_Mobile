<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;


class ProfileController extends Controller
{
    /**
     * GET /api/profile
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Profil berhasil diambil.',
            'data'    => new UserResource($request->user()),
        ]);
    }

    /**
     * PUT /api/profile
     * Semua field opsional: kirim hanya yang ingin diubah.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'nama_lengkap' => ['sometimes', 'required', 'string', 'max:100'],
            'no_hp'        => ['sometimes', 'nullable', 'string', 'regex:/^(\+62|62|0)8[0-9]{7,12}$/'],
            'kelurahan'    => ['sometimes', 'nullable', 'string', 'max:60'],
            'rt_rw'        => ['sometimes', 'nullable', 'digits:4'],
            'foto_profil'  => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'no_hp.regex'     => 'Format nomor HP tidak valid. Contoh: 081234567890.',
            'rt_rw.digits'    => 'RT/RW harus 4 digit angka. Contoh: 0305 untuk RT 03 RW 05.',
            'foto_profil.max' => 'Ukuran foto maksimal 2 MB.',
        ]);

        // Data teks (tanpa foto)
        $data = collect($validated)->except('foto_profil')->all();

        // Foto profil (opsional)
        if ($request->hasFile('foto_profil')) {
            $path = $request->file('foto_profil')->store('foto_profil', 'public');

            if ($user->foto_profil) {
                Storage::disk('public')->delete($user->foto_profil);
            }

            $data['foto_profil'] = $path;
        }

        $user->fill($data)->save();

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'data'    => new UserResource($user),
        ]);
    }
}