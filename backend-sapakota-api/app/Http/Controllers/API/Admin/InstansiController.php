<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Instansi;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InstansiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar instansi.');
            }

            $validated = validator($request->all(), [
                'search' => ['nullable', 'string', 'max:255'],
                'status' => ['nullable', Rule::in(['aktif', 'nonaktif'])],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = Instansi::query()
                ->withCount(['users', 'kategoriLaporan'])
                ->orderBy('nama_instansi')
                ->orderBy('id_instansi');

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                if (empty($actor->id_instansi)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->where('id_instansi', (int) $actor->id_instansi);
                }
            }

            if (! empty($validated['status'])) {
                $query->where('status', $validated['status']);
            }

            if (! empty($validated['search'])) {
                $search = trim((string) $validated['search']);
                $query->where(function (Builder $q) use ($search) {
                    $q->where('nama_instansi', 'like', '%' . $search . '%')
                        ->orWhere('kode', 'like', '%' . $search . '%')
                        ->orWhere('deskripsi', 'like', '%' . $search . '%')
                        ->orWhere('kontak', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%')
                        ->orWhere('alamat', 'like', '%' . $search . '%');
                });
            }

            $instansi = $query->paginate($perPage);

            $items = collect($instansi->items())
                ->map(fn(Instansi $item) => $this->formatInstansi($item, includeCounts: true))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar instansi berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $instansi->currentPage(),
                    'per_page' => $instansi->perPage(),
                    'total' => $instansi->total(),
                    'last_page' => $instansi->lastPage(),
                ],
            ], 200);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $logoBaru = null;

        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menambahkan data instansi.');
            }

            $normalized = [
                'nama_instansi' => $this->trimNullable($request->input('nama_instansi')),
                'kode' => $this->normalisasiKode($request->input('kode')),
                'deskripsi' => $this->trimNullable($request->input('deskripsi')),
                'kontak' => $this->trimNullable($request->input('kontak')),
                'email' => $this->normalisasiEmail($request->input('email')),
                'alamat' => $this->trimNullable($request->input('alamat')),
                'status' => $this->trimNullable($request->input('status')) ?? 'aktif',
                'logo' => $request->file('logo'),
            ];

            $validated = validator($normalized, [
                'nama_instansi' => ['required', 'string', 'min:3', 'max:255'],
                'kode' => ['required', 'string', 'min:2', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('instansi', 'kode')],
                'deskripsi' => ['nullable', 'string', 'max:255'],
                'kontak' => ['nullable', 'string', 'max:64'],
                'email' => ['nullable', 'string', 'email', 'max:255'],
                'alamat' => ['nullable', 'string', 'max:255'],
                'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
                'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            if ($request->hasFile('logo')) {
                $logoBaru = $this->simpanLogo($request, $validated['kode']);
            }

            $instansi = DB::transaction(function () use ($validated, $logoBaru) {
                return Instansi::create([
                    'nama_instansi' => $validated['nama_instansi'],
                    'kode' => $validated['kode'],
                    'deskripsi' => $validated['deskripsi'],
                    'kontak' => $validated['kontak'],
                    'email' => $validated['email'],
                    'alamat' => $validated['alamat'],
                    'logo' => $logoBaru,
                    'status' => $validated['status'],
                ]);
            });

            $instansi->loadCount(['users', 'kategoriLaporan']);

            return response()->json([
                'success' => true,
                'message' => 'Data instansi berhasil disimpan.',
                'data' => $this->formatInstansi($instansi, includeCounts: true),
            ], 201);
        } catch (ValidationException $e) {
            $this->hapusLogoJikaAda($logoBaru);
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            $this->hapusLogoJikaAda($logoBaru);
            return $this->tanganiQueryException($e, 'Gagal menyimpan data instansi ke basis data.');
        } catch (\Throwable $e) {
            $this->hapusLogoJikaAda($logoBaru);
            throw $e;
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian instansi.');
            }

            $instansi = $this->cariInstansiAtauGagal($id);

            if ($actor->isPetugas() && ! $actor->isAdmin() && (int) $actor->id_instansi !== (int) $instansi->id_instansi) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses data instansi di luar unit kerja Anda.');
            }

            $instansi->loadCount(['users', 'kategoriLaporan']);

            return response()->json([
                'success' => true,
                'message' => 'Rincian instansi berhasil dimuat.',
                'data' => $this->formatInstansi($instansi, includeCounts: true),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data instansi tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $logoBaru = null;

        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang memperbarui data instansi.');
            }

            $instansi = $this->cariInstansiAtauGagal($id);

            $payload = [];
            $rules = [];

            if ($request->has('nama_instansi')) {
                $payload['nama_instansi'] = $this->trimNullable($request->input('nama_instansi'));
                $rules['nama_instansi'] = ['required', 'string', 'min:3', 'max:255'];
            }
            if ($request->has('kode')) {
                $payload['kode'] = $this->normalisasiKode($request->input('kode'));
                $rules['kode'] = [
                    'required',
                    'string',
                    'min:2',
                    'max:32',
                    'regex:/^[A-Z0-9_-]+$/',
                    Rule::unique('instansi', 'kode')->ignore($instansi->id_instansi, 'id_instansi'),
                ];
            }
            if ($request->has('deskripsi')) {
                $payload['deskripsi'] = $this->trimNullable($request->input('deskripsi'));
                $rules['deskripsi'] = ['nullable', 'string', 'max:255'];
            }
            if ($request->has('kontak')) {
                $payload['kontak'] = $this->trimNullable($request->input('kontak'));
                $rules['kontak'] = ['nullable', 'string', 'max:64'];
            }
            if ($request->has('email')) {
                $payload['email'] = $this->normalisasiEmail($request->input('email'));
                $rules['email'] = ['nullable', 'string', 'email', 'max:255'];
            }
            if ($request->has('alamat')) {
                $payload['alamat'] = $this->trimNullable($request->input('alamat'));
                $rules['alamat'] = ['nullable', 'string', 'max:255'];
            }
            if ($request->has('status')) {
                $payload['status'] = $this->trimNullable($request->input('status'));
                $rules['status'] = ['required', Rule::in(['aktif', 'nonaktif'])];
            }
            if ($request->hasFile('logo')) {
                $payload['logo'] = $request->file('logo');
                $rules['logo'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui.',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            $logoLama = $instansi->logo;
            $kodeTarget = $validated['kode'] ?? $instansi->kode;

            if ($request->hasFile('logo')) {
                $logoBaru = $this->simpanLogo($request, $kodeTarget);
                $validated['logo'] = $logoBaru;
            }

            DB::transaction(function () use ($instansi, $validated) {
                $instansi->update($validated);
            });

            if ($logoBaru) {
                $this->hapusLogoJikaAda($logoLama);
            }

            $instansi->loadCount(['users', 'kategoriLaporan']);

            return response()->json([
                'success' => true,
                'message' => 'Data instansi berhasil diperbarui.',
                'data' => $this->formatInstansi($instansi, includeCounts: true),
            ], 200);
        } catch (ModelNotFoundException) {
            $this->hapusLogoJikaAda($logoBaru);
            return response()->json([
                'success' => false,
                'message' => 'Data instansi tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            $this->hapusLogoJikaAda($logoBaru);
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            $this->hapusLogoJikaAda($logoBaru);
            return $this->tanganiQueryException($e, 'Gagal memperbarui data instansi pada basis data.');
        } catch (\Throwable $e) {
            $this->hapusLogoJikaAda($logoBaru);
            throw $e;
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus data instansi.');
            }

            $instansi = $this->cariInstansiAtauGagal($id);
            $instansi->loadCount(['users', 'kategoriLaporan']);

            if ($instansi->users_count > 0 || $instansi->kategori_laporan_count > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data instansi tidak dapat dihapus karena masih digunakan oleh akun pengguna atau kategori laporan.',
                ], 409);
            }

            $logoLama = $instansi->logo;

            DB::transaction(function () use ($instansi) {
                $instansi->delete();
            });

            $this->hapusLogoJikaAda($logoLama);

            return response()->json([
                'success' => true,
                'message' => 'Data instansi berhasil dihapus.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data instansi tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus data instansi dari basis data.');
        }
    }

    private function simpanLogo(Request $request, string $kode): string
    {
        $file = $request->file('logo');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $safeKode = preg_replace('/[^A-Z0-9_-]/', '', strtoupper($kode)) ?: 'INSTANSI';
        $filename = 'logo_' . $safeKode . '_' . Str::random(12) . '.' . $ext;

        return $file->storeAs("instansi/{$safeKode}", $filename, 'public');
    }

    private function hapusLogoJikaAda(?string $path): void
    {
        if (! empty($path) && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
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

    private function cariInstansiAtauGagal(int $id): Instansi
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(Instansi::class, [$id]);
        }

        return Instansi::query()->findOrFail($id);
    }

    private function trimNullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function normalisasiKode(mixed $value): ?string
    {
        $trimmed = $this->trimNullable($value);
        return $trimmed === null ? null : strtoupper($trimmed);
    }

    private function normalisasiEmail(mixed $value): ?string
    {
        $trimmed = $this->trimNullable($value);
        return $trimmed === null ? null : strtolower($trimmed);
    }

    private function formatInstansi(Instansi $instansi, bool $includeCounts = false): array
    {
        $data = [
            'id_instansi' => $instansi->id_instansi,
            'nama_instansi' => $instansi->nama_instansi,
            'kode' => $instansi->kode,
            'deskripsi' => $instansi->deskripsi,
            'kontak' => $instansi->kontak,
            'email' => $instansi->email,
            'alamat' => $instansi->alamat,
            'logo' => $instansi->logo,
            'logo_url' => $instansi->resolveLogoUrl(),
            'status' => $instansi->status,
            'created_at' => optional($instansi->created_at)->toIso8601String(),
            'updated_at' => optional($instansi->updated_at)->toIso8601String(),
        ];

        if ($includeCounts) {
            $data['users_count'] = (int) ($instansi->users_count ?? 0);
            $data['kategori_laporan_count'] = (int) ($instansi->kategori_laporan_count ?? 0);
        }

        return $data;
    }

    private function namaAtribut(): array
    {
        return [
            'nama_instansi' => 'nama instansi',
            'kode' => 'kode instansi',
            'deskripsi' => 'deskripsi instansi',
            'kontak' => 'informasi kontak instansi',
            'email' => 'alamat email instansi',
            'alamat' => 'alamat instansi',
            'logo' => 'logo instansi',
            'status' => 'status instansi',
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
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'unique' => 'Nilai kolom :attribute telah terdaftar dan tidak diperkenankan ganda.',
            'regex' => 'Format penulisan kolom :attribute hanya diperkenankan memuat huruf kapital, angka, tanda hubung, atau garis bawah.',
            'image' => 'Input :attribute harus berupa berkas gambar yang sah.',
            'mimes' => 'Format :attribute harus berupa JPG, JPEG, PNG, atau WEBP.',
            'status.in' => 'Status instansi harus bernilai aktif atau nonaktif.',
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
                    'message' => 'Kode instansi telah terdaftar dan tidak diperkenankan ganda.',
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
