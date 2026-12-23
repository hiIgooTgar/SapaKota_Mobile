<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\KategoriLaporan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KategoriLaporanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar kategori laporan.');
            }

            $validated = validator($request->all(), [
                'id_instansi' => ['nullable', 'integer', 'exists:instansi,id_instansi'],
                'ai_label' => ['nullable', 'string', 'max:40'],
                'search' => ['nullable', 'string', 'max:80'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = KategoriLaporan::query()
                ->with('instansi:id_instansi,nama_instansi,kode,kontak')
                ->withCount('laporan')
                ->orderBy('nama_kategori')
                ->orderBy('id_kategori');

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                if (empty($actor->id_instansi)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->where('id_instansi', (int) $actor->id_instansi);
                }
            } elseif (! empty($validated['id_instansi'])) {
                $query->where('id_instansi', (int) $validated['id_instansi']);
            }

            if (! empty($validated['ai_label'])) {
                $label = $this->normalisasiLabel($validated['ai_label']);
                if ($label !== null) {
                    $query->where('ai_label', $label);
                }
            }

            if (! empty($validated['search'])) {
                $search = trim((string) $validated['search']);
                $query->where(function (Builder $q) use ($search) {
                    $q->where('nama_kategori', 'like', '%' . $search . '%')
                        ->orWhere('deskripsi', 'like', '%' . $search . '%')
                        ->orWhere('ai_label', 'like', '%' . $search . '%');
                });
            }

            $kategori = $query->paginate($perPage);

            $items = collect($kategori->items())
                ->map(fn(KategoriLaporan $item) => $this->formatKategori($item, includeCounts: true))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar kategori laporan berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $kategori->currentPage(),
                    'per_page' => $kategori->perPage(),
                    'total' => $kategori->total(),
                    'last_page' => $kategori->lastPage(),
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
                return $this->forbiddenResponse('Hanya administrator yang berwenang menambahkan kategori laporan.');
            }

            $normalized = [
                'id_instansi' => $request->filled('id_instansi') ? (int) $request->input('id_instansi') : null,
                'nama_kategori' => $this->trimNullable($request->input('nama_kategori')),
                'deskripsi' => $this->trimNullable($request->input('deskripsi')),
                'ai_label' => $this->normalisasiLabel($request->input('ai_label')),
                'ikon' => $this->trimNullable($request->input('ikon')),
            ];

            $validated = validator($normalized, [
                'id_instansi' => ['required', 'integer', 'exists:instansi,id_instansi'],
                'nama_kategori' => ['required', 'string', 'min:3', 'max:80'],
                'deskripsi' => ['nullable', 'string', 'max:2000'],
                'ai_label' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
                'ikon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/i'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $kategori = DB::transaction(function () use ($validated) {
                return KategoriLaporan::create([
                    'id_instansi' => (int) $validated['id_instansi'],
                    'nama_kategori' => $validated['nama_kategori'],
                    'deskripsi' => $validated['deskripsi'],
                    'ai_label' => $validated['ai_label'],
                    'ikon' => $validated['ikon'],
                ]);
            });

            $kategori->load('instansi:id_instansi,nama_instansi,kode,kontak');
            $kategori->loadCount('laporan');

            return response()->json([
                'success' => true,
                'message' => 'Data kategori laporan berhasil disimpan.',
                'data' => $this->formatKategori($kategori, includeCounts: true),
            ], 201);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menyimpan data kategori laporan ke basis data.');
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian kategori laporan.');
            }

            $kategori = $this->cariKategoriAtauGagal($id);

            if ($actor->isPetugas() && ! $actor->isAdmin() && (int) $actor->id_instansi !== (int) $kategori->id_instansi) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses kategori laporan di luar instansi Anda.');
            }

            $kategori->load('instansi:id_instansi,nama_instansi,kode,kontak');
            $kategori->loadCount('laporan');

            return response()->json([
                'success' => true,
                'message' => 'Rincian kategori laporan berhasil dimuat.',
                'data' => $this->formatKategori($kategori, includeCounts: true),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data kategori laporan tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang memperbarui data kategori laporan.');
            }

            $kategori = $this->cariKategoriAtauGagal($id);

            $payload = [];
            if ($request->has('id_instansi')) {
                $payload['id_instansi'] = $request->filled('id_instansi') ? (int) $request->input('id_instansi') : null;
            }
            if ($request->has('nama_kategori')) {
                $payload['nama_kategori'] = $this->trimNullable($request->input('nama_kategori'));
            }
            if ($request->has('deskripsi')) {
                $payload['deskripsi'] = $this->trimNullable($request->input('deskripsi'));
            }
            if ($request->has('ai_label')) {
                $payload['ai_label'] = $this->normalisasiLabel($request->input('ai_label'));
            }
            if ($request->has('ikon')) {
                $payload['ikon'] = $this->trimNullable($request->input('ikon'));
            }

            $rules = [];
            if (array_key_exists('id_instansi', $payload)) {
                $rules['id_instansi'] = ['required', 'integer', 'exists:instansi,id_instansi'];
            }
            if (array_key_exists('nama_kategori', $payload)) {
                $rules['nama_kategori'] = ['required', 'string', 'min:3', 'max:80'];
            }
            if (array_key_exists('deskripsi', $payload)) {
                $rules['deskripsi'] = ['nullable', 'string', 'max:2000'];
            }
            if (array_key_exists('ai_label', $payload)) {
                $rules['ai_label'] = ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'];
            }
            if (array_key_exists('ikon', $payload)) {
                $rules['ikon'] = ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/i'];
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui.',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            DB::transaction(function () use ($kategori, $validated) {
                $kategori->update($validated);
            });

            $kategori->load('instansi:id_instansi,nama_instansi,kode,kontak');
            $kategori->loadCount('laporan');

            return response()->json([
                'success' => true,
                'message' => 'Data kategori laporan berhasil diperbarui.',
                'data' => $this->formatKategori($kategori, includeCounts: true),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data kategori laporan tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal memperbarui data kategori laporan pada basis data.');
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus data kategori laporan.');
            }

            $kategori = $this->cariKategoriAtauGagal($id);
            $kategori->loadCount('laporan');

            if ($kategori->laporan_count > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kategori laporan tidak dapat dihapus karena masih digunakan oleh data laporan.',
                ], 409);
            }

            DB::transaction(function () use ($kategori) {
                $kategori->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Data kategori laporan berhasil dihapus.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data kategori laporan tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus data kategori laporan dari basis data.');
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

    private function cariKategoriAtauGagal(int $id): KategoriLaporan
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(KategoriLaporan::class, [$id]);
        }

        return KategoriLaporan::query()->findOrFail($id);
    }

    private function trimNullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function normalisasiLabel(mixed $value): ?string
    {
        $trimmed = $this->trimNullable($value);
        if ($trimmed === null) {
            return null;
        }

        return Str::of($trimmed)->lower()->replace([' ', '-'], '_')->toString();
    }

    private function formatKategori(KategoriLaporan $kategori, bool $includeCounts = false): array
    {
        $data = [
            'id_kategori' => $kategori->id_kategori,
            'id_instansi' => $kategori->id_instansi,
            'nama_kategori' => $kategori->nama_kategori,
            'deskripsi' => $kategori->deskripsi,
            'ai_label' => $kategori->ai_label,
            'ikon' => $kategori->ikon,
            'instansi' => $kategori->relationLoaded('instansi') && $kategori->instansi
                ? [
                    'id_instansi' => $kategori->instansi->id_instansi,
                    'nama_instansi' => $kategori->instansi->nama_instansi,
                    'kode' => $kategori->instansi->kode,
                    'kontak' => $kategori->instansi->kontak,
                ]
                : null,
        ];

        if ($includeCounts) {
            $data['laporan_count'] = (int) ($kategori->laporan_count ?? 0);
        }

        return $data;
    }

    private function namaAtribut(): array
    {
        return [
            'id_instansi' => 'instansi penanggung jawab',
            'nama_kategori' => 'nama kategori laporan',
            'deskripsi' => 'uraian kategori laporan',
            'ai_label' => 'label klasifikasi kecerdasan buatan',
            'ikon' => 'ikon kategori',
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
            'exists' => 'Data rujukan pada kolom :attribute tidak ditemukan dalam basis data.',
            'regex' => 'Format penulisan kolom :attribute tidak sesuai ketentuan.',
            'ai_label.regex' => 'Label klasifikasi kecerdasan buatan hanya diperkenankan memuat huruf kecil, angka, dan garis bawah.',
            'ikon.regex' => 'Format ikon kategori hanya diperkenankan memuat huruf, angka, tanda hubung, atau garis bawah.',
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

        if ($sqlState === '23000' && in_array($driverCode, [1451, 1452], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Operasi tidak dapat diproses karena terdapat keterkaitan relasi pada basis data.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' => $fallbackMessage,
        ], 500);
    }
}
