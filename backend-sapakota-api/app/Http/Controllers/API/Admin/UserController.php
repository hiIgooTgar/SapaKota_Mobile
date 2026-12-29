<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hak akses admin dijaga middleware role:admin pada routes/api.php.
 * Kegagalan validasi, data tidak ditemukan, dan galat basis data
 * diseragamkan oleh App\Exceptions\ApiExceptionHandler.
 */
class UserController extends Controller
{
    private const ROLES = ['warga', 'petugas', 'admin'];

    private const STATUSES = ['aktif', 'nonaktif'];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', Rule::in(self::ROLES)],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'id_instansi' => ['nullable', 'integer', 'exists:instansi,id_instansi'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ], $this->pesanValidasi(), $this->namaAtribut());

        $query = User::query()
            ->with('instansi:id_instansi,nama_instansi,kode')
            ->orderBy('nama_lengkap')
            ->orderBy('id_user');

        foreach (['role', 'status', 'id_instansi'] as $filter) {
            if (! empty($validated[$filter])) {
                $query->where($filter, $validated[$filter]);
            }
        }

        if (! empty($validated['search'])) {
            $search = '%'.$validated['search'].'%';
            $query->where(function (Builder $q) use ($search) {
                $q->where('nama_lengkap', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('no_hp', 'like', $search);
            });
        }

        $users = $query->paginate((int) ($validated['per_page'] ?? 15));

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengguna berhasil dimuat.',
            'data' => UserResource::collection($users->items()),
            'meta' => [
                'current_page' => $users->currentPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'last_page' => $users->lastPage(),
            ],
        ], Response::HTTP_OK);
    }

    public function show(int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        return $this->responUser($user, 'Rincian pengguna berhasil dimuat.');
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalisasiEmail($request);

        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:100', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
            'role' => ['required', Rule::in(self::ROLES)],
            ...$this->aturanOpsional(),
        ], $this->pesanValidasi(), $this->namaAtribut());

        $validated = $this->sesuaikanInstansi($validated, $validated['role'], $validated['id_instansi'] ?? null);

        // Akun buatan admin langsung terverifikasi agar dapat masuk tanpa OTP pendaftaran.
        $user = User::create([
            ...$validated,
            'is_verified' => 1,
            'email_verified_at' => now(),
        ]);

        return $this->responUser($user->refresh(), 'Data pengguna berhasil disimpan.', Response::HTTP_CREATED);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);
        $this->normalisasiEmail($request);

        $validated = $request->validate([
            'nama_lengkap' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'email' => [
                'sometimes', 'required', 'string', 'email', 'max:100',
                Rule::unique('users', 'email')->ignore($user->id_user, 'id_user'),
            ],
            'password' => ['sometimes', 'required', 'string', Password::min(8)->letters()->numbers()],
            'role' => ['sometimes', 'required', Rule::in(self::ROLES)],
            ...$this->aturanOpsional(),
        ], $this->pesanValidasi(), $this->namaAtribut());

        if (empty($validated)) {
            return response()->json([
                'success' => false,
                'error_code' => 'VALIDATION_FAILED',
                'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $akunSendiri = $this->isAkunSendiri($request, $user);
        if ($akunSendiri) {
            $this->cegahKunciAkunSendiri($validated);
        }

        if (array_key_exists('role', $validated) || array_key_exists('id_instansi', $validated)) {
            $validated = $this->sesuaikanInstansi(
                $validated,
                $validated['role'] ?? $user->role,
                array_key_exists('id_instansi', $validated) ? $validated['id_instansi'] : $user->id_instansi
            );
        }

        DB::transaction(function () use ($request, $user, $validated, $akunSendiri) {
            $user->fill($validated)->save();

            // Sesi lama tidak boleh tetap berlaku setelah hak akses atau kata sandi berubah.
            if ($user->wasChanged(['password', 'role', 'status'])) {
                $user->tokens()
                    ->when($akunSendiri, fn ($q) => $q->whereKeyNot($request->user()->currentAccessToken()?->getKey()))
                    ->delete();
            }
        });

        return $this->responUser($user, 'Data pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if ($this->isAkunSendiri($request, $user)) {
            return $this->responKonflik('Anda tidak dapat menghapus akun Anda sendiri.');
        }

        // Laporan milik pengguna akan ikut terhapus (cascade), karena itu harus dicegah di sini.
        if ($this->masihDigunakan($user)) {
            return $this->responKonflik('Data pengguna tidak dapat dihapus karena masih terkait dengan laporan, penugasan, atau pengumuman. Nonaktifkan akun sebagai gantinya.');
        }

        $foto = $user->foto_profil;

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            DB::table('email_otps')->where('email', $user->email)->delete();
            $user->delete();
        });

        if (! empty($foto) && Storage::disk('public')->exists($foto)) {
            Storage::disk('public')->delete($foto);
        }

        return response()->json([
            'success' => true,
            'message' => 'Data pengguna berhasil dihapus.',
        ], Response::HTTP_OK);
    }

    private function isAkunSendiri(Request $request, User $user): bool
    {
        return (int) $request->user()->id_user === (int) $user->id_user;
    }

    private function cegahKunciAkunSendiri(array $validated): void
    {
        $errors = [];

        if (($validated['role'] ?? 'admin') !== 'admin') {
            $errors['role'] = ['Anda tidak dapat mengubah peran akun Anda sendiri.'];
        }
        if (($validated['status'] ?? 'aktif') !== 'aktif') {
            $errors['status'] = ['Anda tidak dapat menonaktifkan akun Anda sendiri.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Petugas wajib memiliki instansi, sedangkan warga tidak boleh memilikinya.
     */
    private function sesuaikanInstansi(array $validated, string $role, mixed $idInstansi): array
    {
        if ($role === 'petugas' && empty($idInstansi)) {
            throw ValidationException::withMessages([
                'id_instansi' => ['Petugas wajib terhubung dengan satu instansi.'],
            ]);
        }

        $validated['id_instansi'] = $role === 'warga' ? null : $idInstansi;

        return $validated;
    }

    private function masihDigunakan(User $user): bool
    {
        $id = $user->id_user;

        return DB::table('laporan')->where('id_user', $id)->exists()
            || DB::table('penugasan_laporan')->where('id_petugas', $id)->orWhere('id_admin', $id)->exists()
            || DB::table('pengumuman')->where('id_user', $id)->exists();
    }

    private function normalisasiEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
    }

    private function responUser(User $user, string $message, int $status = Response::HTTP_OK): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => new UserResource($user->load('instansi:id_instansi,nama_instansi,kode')),
        ], $status);
    }

    private function responKonflik(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error_code' => 'DATA_CONFLICT',
            'message' => $message,
        ], Response::HTTP_CONFLICT);
    }

    private function aturanOpsional(): array
    {
        return [
            'id_instansi' => ['sometimes', 'nullable', 'integer', 'exists:instansi,id_instansi'],
            'status' => ['sometimes', 'required', Rule::in(self::STATUSES)],
            'jenis_kelamin' => ['sometimes', 'required', Rule::in(['laki-laki', 'perempuan', 'anonim'])],
            'no_hp' => ['sometimes', 'nullable', 'string', 'regex:/^(\+62|62|0)8[0-9]{7,12}$/'],
            'provinsi' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kabupaten' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kecamatan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kelurahan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'rt_rw' => ['sometimes', 'nullable', 'digits:4'],
            'alamat' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    private function namaAtribut(): array
    {
        return [
            'nama_lengkap' => 'nama lengkap',
            'email' => 'alamat email',
            'password' => 'kata sandi',
            'role' => 'peran pengguna',
            'status' => 'status pengguna',
            'id_instansi' => 'instansi',
            'jenis_kelamin' => 'jenis kelamin',
            'no_hp' => 'nomor HP',
            'rt_rw' => 'RT/RW',
            'search' => 'kata kunci pencarian',
            'per_page' => 'jumlah data per halaman',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'email' => 'Kolom :attribute harus memenuhi format alamat email yang sah.',
            'integer' => 'Kolom :attribute harus berupa bilangan bulat.',
            'in' => 'Nilai kolom :attribute tidak sah.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'unique' => 'Nilai kolom :attribute telah terdaftar dan tidak diperkenankan ganda.',
            'exists' => 'Data rujukan pada kolom :attribute tidak ditemukan dalam basis data.',
            'password.letters' => 'Kata sandi harus memuat sekurang-kurangnya satu huruf.',
            'password.numbers' => 'Kata sandi harus memuat sekurang-kurangnya satu angka.',
            'no_hp.regex' => 'Format nomor HP tidak sah. Contoh: 081234567890.',
            'rt_rw.digits' => 'RT/RW harus terdiri atas 4 angka. Contoh: 0305 untuk RT 03/RW 05.',
        ];
    }
}
