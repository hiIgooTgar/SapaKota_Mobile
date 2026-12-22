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

            if (! empty($validated['search'])) {
                $search = trim((string) $validated['search']);
                $query->where(function (Builder $q) use ($search) {
                    $q->where('nama_instansi', 'like', '%' . $search . '%')
                        ->orWhere('kode', 'like', '%' . $search . '%')
                        ->orWhere('kontak', 'like', '%' . $search . '%');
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
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menambahkan data instansi.');
            }

            $normalized = [
                'nama_instansi' => $this->trimNullable($request->input('nama_instansi')),
                'kode' => $this->normalisasiKode($request->input('kode')),
                'kontak' => $this->trimNullable($request->input('kontak')),
            ];

            $validated = validator($normalized, [
                'nama_instansi' => ['required', 'string', 'min:3', 'max:255'],
                'kode' => ['required', 'string', 'min:2', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('instansi', 'kode')],
                'kontak' => ['nullable', 'string', 'max:64'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $instansi = DB::transaction(function () use ($validated) {
                return Instansi::create([
                    'nama_instansi' => $validated['nama_instansi'],
                    'kode' => $validated['kode'],
                    'kontak' => $validated['kontak'],
                    'created_at' => now(),
                ]);
            });

            $instansi->loadCount(['users', 'kategoriLaporan']);

            return response()->json([
                'success' => true,
                'message' => 'Data instansi berhasil disimpan.',
                'data' => $this->formatInstansi($instansi, includeCounts: true),
            ], 201);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menyimpan data instansi ke basis data.');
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
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang memperbarui data instansi.');
            }

            $instansi = $this->cariInstansiAtauGagal($id);

            $payload = [];
            if ($request->has('nama_instansi')) {
                $payload['nama_instansi'] = $this->trimNullable($request->input('nama_instansi'));
            }
            if ($request->has('kode')) {
                $payload['kode'] = $this->normalisasiKode($request->input('kode'));
            }
            if ($request->has('kontak')) {
                $payload['kontak'] = $this->trimNullable($request->input('kontak'));
            }

            $rules = [];
            if (array_key_exists('nama_instansi', $payload)) {
                $rules['nama_instansi'] = ['required', 'string', 'min:3', 'max:255'];
            }
            if (array_key_exists('kode', $payload)) {
                $rules['kode'] = [
                    'required',
                    'string',
                    'min:2',
                    'max:32',
                    'regex:/^[A-Z0-9_-]+$/',
                    Rule::unique('instansi', 'kode')->ignore($instansi->id_instansi, 'id_instansi'),
                ];
            }
            if (array_key_exists('kontak', $payload)) {
                $rules['kontak'] = ['nullable', 'string', 'max:64'];
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui.',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            DB::transaction(function () use ($instansi, $validated) {
                $instansi->update($validated);
            });

            $instansi->loadCount(['users', 'kategoriLaporan']);

            return response()->json([
                'success' => true,
                'message' => 'Data instansi berhasil diperbarui.',
                'data' => $this->formatInstansi($instansi, includeCounts: true),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data instansi tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal memperbarui data instansi pada basis data.');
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

            DB::transaction(function () use ($instansi) {
                $instansi->delete();
            });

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

    private function formatInstansi(Instansi $instansi, bool $includeCounts = false): array
    {
        $data = [
            'id_instansi' => $instansi->id_instansi,
            'nama_instansi' => $instansi->nama_instansi,
            'kode' => $instansi->kode,
            'kontak' => $instansi->kontak,
            'created_at' => optional($instansi->created_at)->toIso8601String(),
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
            'kontak' => 'informasi kontak instansi',
            'search' => 'kata kunci pencarian',
            'per_page' => 'jumlah data per halaman',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'integer' => 'Kolom :attribute harus berupa bilangan bulat.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'unique' => 'Nilai kolom :attribute telah terdaftar dan tidak diperkenankan ganda.',
            'regex' => 'Format penulisan kolom :attribute hanya diperkenankan memuat huruf kapital, angka, tanda hubung, atau garis bawah.',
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
