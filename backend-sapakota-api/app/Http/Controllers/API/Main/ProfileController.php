<?php

namespace App\Http\Controllers\API\Main;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = User::query()
            ->with('instansi:id_instansi,nama_instansi,kode,kontak')
            ->findOrFail($request->user()->id_user);

        return response()->json([
            'success' => true,
            'message' => 'Data profil pengguna berhasil dimuat.',
            'data' => $this->formatProfile($user),
        ], Response::HTTP_OK);
    }

    public function update(Request $request): JsonResponse
    {
        $user = User::findOrFail($request->user()->id_user);

        $rules = [
            'nama_lengkap' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id_user, 'id_user'),
            ],
            'no_hp' => ['sometimes', 'nullable', 'string', 'min:8', 'max:20'],
            'jenis_kelamin' => ['sometimes', 'required', Rule::in(['laki-laki', 'perempuan', 'anonim'])],
            'provinsi' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kabupaten' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kecamatan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kelurahan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'alamat' => ['sometimes', 'nullable', 'string', 'max:500'],
            'foto_profil' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];

        if ($user->isAdmin()) {
            $rules['id_instansi'] = ['sometimes', 'nullable', 'integer', Rule::exists('instansi', 'id_instansi')];
        }

        $validated = $request->validate($rules, $this->pesanValidasi());

        $fotoLama = $user->foto_profil;
        $fotoBaru = null;
        $emailChanged = false;

        DB::transaction(function () use ($request, $user, $validated, &$fotoBaru, &$emailChanged) {
            if (array_key_exists('nama_lengkap', $validated)) {
                $user->nama_lengkap = trim($validated['nama_lengkap']);
            }

            if (array_key_exists('email', $validated)) {
                $emailBaru = strtolower(trim($validated['email']));
                if ($emailBaru !== $user->email) {
                    $user->email = $emailBaru;
                    $user->email_verified_at = null;
                    $user->is_verified = 0;
                    $emailChanged = true;
                }
            }

            if (array_key_exists('no_hp', $validated)) {
                $user->no_hp = $this->trimNullable($validated['no_hp']);
            }

            if (array_key_exists('jenis_kelamin', $validated)) {
                $user->jenis_kelamin = $validated['jenis_kelamin'];
            }

            foreach (['provinsi', 'kabupaten', 'kecamatan', 'kelurahan', 'alamat'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $user->{$field} = $this->trimNullable($validated[$field]);
                }
            }

            if ($user->isAdmin() && array_key_exists('id_instansi', $validated)) {
                $user->id_instansi = $validated['id_instansi'];
            }

            if ($request->hasFile('foto_profil')) {
                $file = $request->file('foto_profil');
                $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                $filename = 'profil_' . $user->id_user . '_' . Str::random(16) . '.' . $ext;
                $fotoBaru = $file->storeAs("profil/{$user->id_user}", $filename, 'public');
                $user->foto_profil = $fotoBaru;
            }

            $user->save();
        });

        if ($fotoBaru && $fotoLama && Storage::disk('public')->exists($fotoLama)) {
            Storage::disk('public')->delete($fotoLama);
        }

        $user->load('instansi:id_instansi,nama_instansi,kode,kontak');

        return response()->json([
            'success' => true,
            'message' => $emailChanged
                ? 'Data profil diperbarui. Silakan verifikasi ulang alamat email baru Anda.'
                : 'Data profil pengguna berhasil diperbarui.',
            'data' => $this->formatProfile($user),
        ], Response::HTTP_OK);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = User::findOrFail($request->user()->id_user);
        $wajibKataSandiLama = ! empty($user->password);

        $validated = $request->validate(
            [
                'current_password' => [$wajibKataSandiLama ? 'required' : 'nullable', 'string'],
                'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
            ],
            $this->pesanValidasi()
        );

        if ($wajibKataSandiLama && ! Hash::check($validated['current_password'], (string) $user->password)) {
            return response()->json([
                'success' => false,
                'error_code' => 'INVALID_CURRENT_PASSWORD',
                'message' => 'Kata sandi saat ini tidak sesuai.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::transaction(function () use ($user, $validated) {
            $user->password = $validated['password'];
            $user->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi akun berhasil diperbarui.',
        ], Response::HTTP_OK);
    }

    public function updateFcmToken(Request $request): JsonResponse
    {
        $user = User::findOrFail($request->user()->id_user);

        $validated = $request->validate(
            [
                'fcm_token' => ['required', 'string', 'max:255'],
            ],
            $this->pesanValidasi()
        );

        DB::transaction(function () use ($user, $validated) {
            $user->fcm_token = trim($validated['fcm_token']);
            $user->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Token perangkat notifikasi berhasil diperbarui.',
            'data' => [
                'id_user' => $user->id_user,
                'fcm_token' => $user->fcm_token,
            ],
        ], Response::HTTP_OK);
    }

    private function trimNullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function formatProfile(User $user): array
    {
        return [
            'id_user' => $user->id_user,
            'firebase_uid' => $user->firebase_uid,
            'id_instansi' => $user->id_instansi,
            'instansi' => $user->instansi,
            'nama_lengkap' => $user->nama_lengkap,
            'email' => $user->email,
            'email_verified_at' => optional($user->email_verified_at)->toIso8601String(),
            'jenis_kelamin' => $user->jenis_kelamin,
            'provinsi' => $user->provinsi,
            'kabupaten' => $user->kabupaten,
            'kecamatan' => $user->kecamatan,
            'kelurahan' => $user->kelurahan,
            'alamat' => $user->alamat,
            'no_hp' => $user->no_hp,
            'role' => $user->role,
            'status' => $user->status,
            'foto_profil' => $user->foto_profil,
            'foto_profil_url' => $this->resolveFotoProfilUrl($user->foto_profil),
            'is_verified' => (int) $user->is_verified,
            'fcm_token' => $user->fcm_token,
            'created_at' => optional($user->created_at)->toIso8601String(),
            'updated_at' => optional($user->updated_at)->toIso8601String(),
        ];
    }

    private function resolveFotoProfilUrl(?string $fotoProfil): ?string
    {
        if ($fotoProfil === null) {
            return null;
        }

        $path = trim($fotoProfil);
        if ($path === '') {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        $normalized = ltrim($path, '/');
        if (Str::startsWith($normalized, 'storage/')) {
            $normalized = substr($normalized, strlen('storage/'));
        }

        $baseUrl = rtrim((string) config('filesystems.disks.public.url', ''), '/');
        if ($baseUrl !== '') {
            return $baseUrl . '/' . $normalized;
        }

        return asset('storage/' . $normalized);
    }

    private function pesanValidasi(): array
    {
        return [
            'nama_lengkap.required' => 'Kolom nama lengkap wajib diisi apabila disertakan.',
            'nama_lengkap.string' => 'Kolom nama lengkap harus berupa teks.',
            'nama_lengkap.min' => 'Kolom nama lengkap minimal terdiri atas :min karakter.',
            'nama_lengkap.max' => 'Kolom nama lengkap maksimal terdiri atas :max karakter.',

            'email.required' => 'Kolom alamat email wajib diisi apabila disertakan.',
            'email.string' => 'Kolom alamat email harus berupa teks.',
            'email.email' => 'Kolom alamat email harus memenuhi format alamat email yang sah.',
            'email.max' => 'Kolom alamat email maksimal terdiri atas :max karakter.',
            'email.unique' => 'Alamat email tersebut telah digunakan oleh akun pengguna lain.',

            'no_hp.string' => 'Kolom nomor telepon seluler harus berupa teks.',
            'no_hp.min' => 'Kolom nomor telepon seluler minimal terdiri atas :min karakter.',
            'no_hp.max' => 'Kolom nomor telepon seluler maksimal terdiri atas :max karakter.',

            'jenis_kelamin.required' => 'Kolom jenis kelamin wajib diisi apabila disertakan.',
            'jenis_kelamin.in' => 'Kolom jenis kelamin harus bernilai laki-laki, perempuan, atau anonim.',

            'provinsi.string' => 'Kolom provinsi harus berupa teks.',
            'provinsi.max' => 'Kolom provinsi maksimal terdiri atas :max karakter.',

            'kabupaten.string' => 'Kolom kabupaten harus berupa teks.',
            'kabupaten.max' => 'Kolom kabupaten maksimal terdiri atas :max karakter.',

            'kecamatan.string' => 'Kolom kecamatan harus berupa teks.',
            'kecamatan.max' => 'Kolom kecamatan maksimal terdiri atas :max karakter.',

            'kelurahan.string' => 'Kolom kelurahan harus berupa teks.',
            'kelurahan.max' => 'Kolom kelurahan maksimal terdiri atas :max karakter.',

            'alamat.string' => 'Kolom alamat harus berupa teks.',
            'alamat.max' => 'Kolom alamat maksimal terdiri atas :max karakter.',

            'id_instansi.integer' => 'Kolom instansi harus berupa angka.',
            'id_instansi.exists' => 'Instansi yang dipilih tidak ditemukan.',

            'foto_profil.image' => 'Input foto profil harus berupa gambar yang sah.',
            'foto_profil.mimes' => 'Format foto profil harus berupa JPG, JPEG, PNG, atau WEBP.',
            'foto_profil.max' => 'Ukuran foto profil maksimal adalah 2048 kilobita.',

            'current_password.required' => 'Kolom kata sandi saat ini wajib diisi.',
            'current_password.string' => 'Kolom kata sandi saat ini harus berupa teks.',

            'password.required' => 'Kolom kata sandi baru wajib diisi.',
            'password.string' => 'Kolom kata sandi baru harus berupa teks.',
            'password.min' => 'Kata sandi baru minimal terdiri atas :min karakter.',
            'password.letters' => 'Kata sandi baru harus memuat sekurang-kurangnya satu huruf.',
            'password.numbers' => 'Kata sandi baru harus memuat sekurang-kurangnya satu angka.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak sesuai.',

            'fcm_token.required' => 'Kolom token perangkat notifikasi wajib diisi.',
            'fcm_token.string' => 'Kolom token perangkat notifikasi harus berupa teks.',
            'fcm_token.max' => 'Kolom token perangkat notifikasi maksimal terdiri atas :max karakter.',
        ];
    }
}