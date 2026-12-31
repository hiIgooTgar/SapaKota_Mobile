<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\FirebaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar pengguna.');
            }

            $validated = validator($request->all(), [
                'search' => ['nullable', 'string', 'max:100'],
                'role' => ['nullable', 'string', Rule::in(['warga', 'petugas', 'admin'])],
                'status' => ['nullable', 'string', Rule::in(['aktif', 'nonaktif'])],
                'id_instansi' => ['nullable', 'integer', 'exists:instansi,id_instansi'],
                'kelurahan' => ['nullable', 'string', 'max:60'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = User::query()
                ->with('instansi:id_instansi,nama_instansi,kode,kontak')
                ->withCount('laporan')
                ->orderByDesc('id_user');

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                if (empty($actor->id_instansi)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->where('role', 'petugas')
                        ->where('id_instansi', (int) $actor->id_instansi);
                }
            } else {
                if (! empty($validated['role'])) {
                    $query->where('role', $validated['role']);
                }

                if (! empty($validated['id_instansi'])) {
                    $query->where('id_instansi', (int) $validated['id_instansi']);
                }
            }

            if (! empty($validated['status'])) {
                $query->where('status', $validated['status']);
            }

            if (! empty($validated['kelurahan'])) {
                $query->where('kelurahan', 'like', '%' . trim((string) $validated['kelurahan']) . '%');
            }

            if (! empty($validated['search'])) {
                $search = trim((string) $validated['search']);
                $query->where(function (Builder $q) use ($search) {
                    $q->where('nama_lengkap', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%')
                        ->orWhere('no_hp', 'like', '%' . $search . '%')
                        ->orWhere('firebase_uid', 'like', '%' . $search . '%');
                });
            }

            $users = $query->paginate($perPage);

            $items = collect($users->items())
                ->map(fn(User $item) => $this->formatUser($item, includeCounts: true))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar pengguna berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $users->currentPage(),
                    'per_page' => $users->perPage(),
                    'total' => $users->total(),
                    'last_page' => $users->lastPage(),
                ],
            ], 200);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menambahkan data pengguna.');
            }

            $normalized = [
                'firebase_uid' => $this->trimNullable($request->input('firebase_uid')),
                'id_instansi' => $request->filled('id_instansi') ? (int) $request->input('id_instansi') : null,
                'nama_lengkap' => $this->trimNullable($request->input('nama_lengkap')),
                'email' => is_string($request->input('email'))
                    ? strtolower(trim($request->input('email')))
                    : null,
                'password' => $request->input('password'),
                'no_hp' => $this->trimNullable($request->input('no_hp')),
                'kelurahan' => $this->trimNullable($request->input('kelurahan')),
                'rt_rw' => $this->trimNullable($request->input('rt_rw')),
                'role' => $request->filled('role') ? trim((string) $request->input('role')) : 'warga',
                'status' => $request->filled('status') ? trim((string) $request->input('status')) : 'aktif',
                'foto_profil' => $this->trimNullable($request->input('foto_profil')),
                'fcm_token' => $this->trimNullable($request->input('fcm_token')),
            ];

            $validated = validator($normalized, [
                'firebase_uid' => ['nullable', 'string', 'max:128', Rule::unique('users', 'firebase_uid')],
                'id_instansi' => [
                    'nullable',
                    'integer',
                    'exists:instansi,id_instansi',
                    Rule::requiredIf(fn() => ($normalized['role'] ?? null) === 'petugas'),
                ],
                'nama_lengkap' => ['required', 'string', 'min:2', 'max:100'],
                'email' => ['required', 'string', 'email', 'max:100', Rule::unique('users', 'email')],
                'password' => ['nullable', 'string', Password::min(8)->letters()->numbers()],
                'no_hp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
                'kelurahan' => ['nullable', 'string', 'max:60'],
                'rt_rw' => ['nullable', 'string', 'size:4'],
                'role' => ['required', 'string', Rule::in(['warga', 'petugas', 'admin'])],
                'status' => ['required', 'string', Rule::in(['aktif', 'nonaktif'])],
                'foto_profil' => ['nullable', 'string', 'max:255'],
                'fcm_token' => ['nullable', 'string', 'max:255'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $user = DB::transaction(function () use ($validated) {
                return User::create([
                    'firebase_uid' => $validated['firebase_uid'],
                    'id_instansi' => $validated['id_instansi'] !== null ? (int) $validated['id_instansi'] : null,
                    'nama_lengkap' => $validated['nama_lengkap'],
                    'email' => $validated['email'],
                    'password' => $validated['password'] ?? Str::random(32),
                    'no_hp' => $validated['no_hp'],
                    'kelurahan' => $validated['kelurahan'],
                    'rt_rw' => $validated['rt_rw'],
                    'role' => $validated['role'],
                    'status' => $validated['status'],
                    'foto_profil' => $validated['foto_profil'],
                    'fcm_token' => $validated['fcm_token'],
                ]);
            });

            $user->load('instansi:id_instansi,nama_instansi,kode,kontak');
            $this->sinkronkanKeFirebase($user);

            return response()->json([
                'success' => true,
                'message' => 'Data pengguna berhasil disimpan.',
                'data' => $this->formatUser($user),
            ], 201);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menyimpan data pengguna ke basis data.');
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian pengguna.');
            }

            $user = $this->cariUserAtauGagal($id);

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                $samaInstansi = ! empty($actor->id_instansi)
                    && (int) $user->id_instansi === (int) $actor->id_instansi
                    && $user->role === 'petugas';

                if (! $samaInstansi) {
                    return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses data pengguna di luar unit kerja Anda.');
                }
            }

            $user->load('instansi:id_instansi,nama_instansi,kode,kontak');
            $user->loadCount('laporan');

            return response()->json([
                'success' => true,
                'message' => 'Rincian pengguna berhasil dimuat.',
                'data' => $this->formatUser($user, includeCounts: true),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data pengguna tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang memperbarui data pengguna.');
            }

            $user = $this->cariUserAtauGagal($id);
            $payload = [];

            foreach (['nama_lengkap', 'no_hp', 'kelurahan', 'rt_rw', 'foto_profil', 'fcm_token', 'firebase_uid'] as $field) {
                if ($request->has($field)) {
                    $payload[$field] = $this->trimNullable($request->input($field));
                }
            }

            if ($request->has('email')) {
                $payload['email'] = is_string($request->input('email'))
                    ? strtolower(trim($request->input('email')))
                    : null;
            }
            if ($request->has('id_instansi')) {
                $payload['id_instansi'] = $request->filled('id_instansi') ? (int) $request->input('id_instansi') : null;
            }
            if ($request->has('role')) {
                $payload['role'] = $this->trimNullable($request->input('role'));
            }
            if ($request->has('status')) {
                $payload['status'] = $this->trimNullable($request->input('status'));
            }
            if ($request->filled('password')) {
                $payload['password'] = $request->input('password');
            }

            $roleEfektif = $payload['role'] ?? $user->role;
            $instansiEfektif = array_key_exists('id_instansi', $payload)
                ? $payload['id_instansi']
                : $user->id_instansi;

            if ($roleEfektif === 'petugas' && empty($instansiEfektif)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi data tidak terpenuhi. Mohon periksa kembali isian Anda.',
                    'errors' => [
                        'id_instansi' => ['Kolom instansi penanggung jawab wajib diisi untuk peran petugas.'],
                    ],
                ], 422);
            }

            $rules = [];
            if (array_key_exists('firebase_uid', $payload)) {
                $rules['firebase_uid'] = [
                    'nullable',
                    'string',
                    'max:128',
                    Rule::unique('users', 'firebase_uid')->ignore($user->id_user, 'id_user'),
                ];
            }
            if (array_key_exists('id_instansi', $payload)) {
                $rules['id_instansi'] = ['nullable', 'integer', 'exists:instansi,id_instansi'];
            }
            if (array_key_exists('nama_lengkap', $payload)) {
                $rules['nama_lengkap'] = ['required', 'string', 'min:2', 'max:100'];
            }
            if (array_key_exists('email', $payload)) {
                $rules['email'] = [
                    'required',
                    'string',
                    'email',
                    'max:100',
                    Rule::unique('users', 'email')->ignore($user->id_user, 'id_user'),
                ];
            }
            if (array_key_exists('password', $payload)) {
                $rules['password'] = ['required', 'string', Password::min(8)->letters()->numbers()];
            }
            if (array_key_exists('no_hp', $payload)) {
                $rules['no_hp'] = ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'];
            }
            if (array_key_exists('kelurahan', $payload)) {
                $rules['kelurahan'] = ['nullable', 'string', 'max:60'];
            }
            if (array_key_exists('rt_rw', $payload)) {
                $rules['rt_rw'] = ['nullable', 'string', 'size:4'];
            }
            if (array_key_exists('role', $payload)) {
                $rules['role'] = ['required', 'string', Rule::in(['warga', 'petugas', 'admin'])];
            }
            if (array_key_exists('status', $payload)) {
                $rules['status'] = ['required', 'string', Rule::in(['aktif', 'nonaktif'])];
            }
            if (array_key_exists('foto_profil', $payload)) {
                $rules['foto_profil'] = ['nullable', 'string', 'max:255'];
            }
            if (array_key_exists('fcm_token', $payload)) {
                $rules['fcm_token'] = ['nullable', 'string', 'max:255'];
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui.',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            $cabutToken = (isset($validated['status']) && $validated['status'] === 'nonaktif')
                || array_key_exists('password', $validated);

            DB::transaction(function () use ($user, $validated, $cabutToken) {
                $user->update($validated);

                if ($cabutToken) {
                    $user->tokens()->delete();
                }
            });

            $user->load('instansi:id_instansi,nama_instansi,kode,kontak');
            $this->sinkronkanKeFirebase($user);

            return response()->json([
                'success' => true,
                'message' => 'Data pengguna berhasil diperbarui.',
                'data' => $this->formatUser($user),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data pengguna tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal memperbarui data pengguna pada basis data.');
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus data pengguna.');
            }

            $user = $this->cariUserAtauGagal($id);

            if ((int) $actor->id_user === (int) $user->id_user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Administrator tidak diperkenankan menghapus akun yang sedang digunakan.',
                ], 409);
            }

            if ($user->laporan()->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data pengguna tidak dapat dihapus karena masih memiliki riwayat laporan. Ubah status menjadi nonaktif.',
                ], 409);
            }

            DB::transaction(function () use ($user) {
                $user->tokens()->delete();
                $user->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Data pengguna berhasil dihapus.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data pengguna tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus data pengguna dari basis data.');
        }
    }

    private function isAdminOrPetugas(?User $actor): bool
    {
        return $actor !== null && ($actor->isAdmin() || $actor->isPetugas());
    }

    private function forbiddenResponse(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], 403);
    }

    private function cariUserAtauGagal(int $id): User
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(User::class, [$id]);
        }

        return User::query()->findOrFail($id);
    }

    private function trimNullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function sinkronkanKeFirebase(User $user): void
    {
        if (empty($user->firebase_uid) || ! class_exists(FirebaseService::class)) {
            return;
        }

        try {
            app(FirebaseService::class)->syncUserProfile($user->firebase_uid, [
                'id_user' => $user->id_user,
                'nama_lengkap' => $user->nama_lengkap,
                'email' => $user->email,
                'role' => $user->role,
                'status' => $user->status,
                'id_instansi' => $user->id_instansi,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal menyinkronkan data pengguna ke Firebase Realtime Database.', [
                'id_user' => $user->id_user,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function formatUser(User $user, bool $includeCounts = false): array
    {
        $data = [
            'id_user' => $user->id_user,
            'firebase_uid' => $user->firebase_uid,
            'id_instansi' => $user->id_instansi,
            'nama_lengkap' => $user->nama_lengkap,
            'email' => $user->email,
            'no_hp' => $user->no_hp,
            'kelurahan' => $user->kelurahan,
            'rt_rw' => $user->rt_rw,
            'role' => $user->role,
            'status' => $user->status,
            'foto_profil' => $user->foto_profil,
            'instansi' => $user->relationLoaded('instansi') && $user->instansi
                ? [
                    'id_instansi' => $user->instansi->id_instansi,
                    'nama_instansi' => $user->instansi->nama_instansi,
                    'kode' => $user->instansi->kode,
                    'kontak' => $user->instansi->kontak,
                ]
                : null,
            'created_at' => optional($user->created_at)->toIso8601String(),
            'updated_at' => optional($user->updated_at)->toIso8601String(),
        ];

        if ($includeCounts) {
            $data['laporan_count'] = (int) ($user->laporan_count ?? 0);
        }

        return $data;
    }

    private function namaAtribut(): array
    {
        return [
            'firebase_uid' => 'identifikasi pengguna Firebase',
            'id_instansi' => 'instansi penanggung jawab',
            'nama_lengkap' => 'nama lengkap',
            'email' => 'alamat pos-el',
            'password' => 'kata sandi',
            'no_hp' => 'nomor telepon seluler',
            'kelurahan' => 'kelurahan',
            'rt_rw' => 'rukun tetangga dan rukun warga',
            'role' => 'peran pengguna',
            'status' => 'status akun',
            'foto_profil' => 'tautan foto profil',
            'fcm_token' => 'token perangkat notifikasi',
            'search' => 'kata kunci pencarian',
            'per_page' => 'jumlah data per halaman',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'required_if' => 'Kolom :attribute wajib diisi apabila peran pengguna adalah petugas.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'integer' => 'Kolom :attribute harus berupa bilangan bulat.',
            'email' => 'Kolom :attribute harus memenuhi format alamat pos-el yang sah.',
            'size.string' => 'Kolom :attribute harus terdiri atas tepat :size karakter.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'unique' => 'Nilai kolom :attribute telah terdaftar dan tidak diperkenankan ganda.',
            'exists' => 'Data rujukan pada kolom :attribute tidak ditemukan dalam basis data.',
            'in' => 'Nilai kolom :attribute tidak termasuk dalam daftar pilihan yang sah.',
            'regex' => 'Format penulisan kolom :attribute tidak sesuai ketentuan.',
            'password.min' => 'Kata sandi sekurang-kurangnya terdiri atas :min karakter.',
            'password.letters' => 'Kata sandi harus memuat sekurang-kurangnya satu huruf.',
            'password.numbers' => 'Kata sandi harus memuat sekurang-kurangnya satu angka.',
        ];
    }

    private function responValidasiGagal(ValidationException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Validasi data tidak terpenuhi. Mohon periksa kembali isian Anda.',
            'errors' => $e->errors(),
        ], 422);
    }

    private function tanganiQueryException(QueryException $e, string $fallbackMessage): JsonResponse
    {
        $sqlState = $e->errorInfo[0] ?? null;
        $driverCode = $e->errorInfo[1] ?? null;

        if ($sqlState === '23000') {
            if ($driverCode === 1062) {
                return response()->json([
                    'success' => false,
                    'message' => 'Alamat pos-el atau identifikasi pengguna Firebase telah terdaftar.',
                ], 409);
            }

            if (in_array($driverCode, [1451, 1452], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Operasi tidak dapat diproses karena terdapat keterkaitan relasi pada basis data.',
                ], 409);
            }
        }

        return response()->json([
            'success' => false,
            'message' => $fallbackMessage,
        ], 500);
    }
}