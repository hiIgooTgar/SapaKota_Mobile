<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Profil pengguna berhasil dimuat.',
            'data' => new UserResource($request->user()),
        ], Response::HTTP_OK);
    }

    /**
     * Semua ruas bersifat opsional: kirim hanya yang ingin diubah.
     * Email, role, status, dan instansi sengaja tidak dapat diubah dari sini.
     *
     * Untuk mengunggah foto, kirim POST multipart/form-data dengan ruas
     * _method=PUT karena PHP tidak membaca berkas pada permintaan PUT murni.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'nama_lengkap' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'jenis_kelamin' => ['sometimes', 'required', Rule::in(['laki-laki', 'perempuan', 'anonim'])],
            'no_hp' => ['sometimes', 'nullable', 'string', 'regex:/^(\+62|62|0)8[0-9]{7,12}$/'],
            'provinsi' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kabupaten' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kecamatan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kelurahan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'rt_rw' => ['sometimes', 'nullable', 'digits:4'],
            'alamat' => ['sometimes', 'nullable', 'string', 'max:255'],
            'foto_profil' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], $this->pesanValidasi(), $this->namaAtribut());

        if (empty($validated)) {
            return response()->json([
                'success' => false,
                'error_code' => 'VALIDATION_FAILED',
                'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $fotoLama = $user->foto_profil;
        $fotoBaru = null;

        if ($request->hasFile('foto_profil')) {
            $fotoBaru = $request->file('foto_profil')->store('foto_profil', 'public');
            $validated['foto_profil'] = $fotoBaru;
        }

        try {
            $user->fill($validated)->save();
        } catch (\Throwable $e) {
            $this->hapusFotoJikaAda($fotoBaru);
            throw $e;
        }

        if ($fotoBaru !== null) {
            $this->hapusFotoJikaAda($fotoLama);
        }

        return response()->json([
            'success' => true,
            'message' => 'Profil pengguna berhasil diperbarui.',
            'data' => new UserResource($user),
        ], Response::HTTP_OK);
    }

    private function hapusFotoJikaAda(?string $path): void
    {
        if (! empty($path) && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    private function namaAtribut(): array
    {
        return [
            'nama_lengkap' => 'nama lengkap',
            'jenis_kelamin' => 'jenis kelamin',
            'no_hp' => 'nomor HP',
            'rt_rw' => 'RT/RW',
            'foto_profil' => 'foto profil',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'image' => 'Input :attribute harus berupa berkas gambar yang sah.',
            'mimes' => 'Format :attribute harus berupa JPG, JPEG, PNG, atau WEBP.',
            'jenis_kelamin.in' => 'Jenis kelamin harus bernilai laki-laki, perempuan, atau anonim.',
            'no_hp.regex' => 'Format nomor HP tidak sah. Contoh: 081234567890.',
            'rt_rw.digits' => 'RT/RW harus terdiri atas 4 angka. Contoh: 0305 untuk RT 03/RW 05.',
            'foto_profil.max' => 'Ukuran foto profil paling besar 2 MB.',
        ];
    }
}
