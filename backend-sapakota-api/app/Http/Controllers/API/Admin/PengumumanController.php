<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PengumumanController extends Controller
{
    private const DISK = 'public';
    private const STATUS_PUBLIKASI = ['draft', 'publish', 'arsip'];
    private const MIME_DIIZINKAN = ['image/jpeg', 'image/png', 'image/webp'];

    public function index(Request $request): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar pengumuman.');
            }

            $validated = validator($request->all(), [
                'status_publikasi' => ['nullable', 'string', Rule::in(self::STATUS_PUBLIKASI)],
                'search' => ['nullable', 'string', 'max:200'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = Pengumuman::query()
                ->with('penulis:id_user,nama_lengkap,email,role')
                ->orderByDesc('tgl_terbit')
                ->orderByDesc('id_pengumuman');

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                $query->where('status_publikasi', 'publish');
            } elseif (! empty($validated['status_publikasi'])) {
                $query->where('status_publikasi', $validated['status_publikasi']);
            }

            if (! empty($validated['search'])) {
                $search = trim((string) $validated['search']);
                $query->where(function (Builder $q) use ($search) {
                    $q->where('judul', 'like', '%' . $search . '%')
                        ->orWhere('slug', 'like', '%' . $search . '%')
                        ->orWhere('ringkasan', 'like', '%' . $search . '%')
                        ->orWhere('isi', 'like', '%' . $search . '%');
                });
            }

            $pengumuman = $query->paginate($perPage);

            $items = collect($pengumuman->items())
                ->map(fn(Pengumuman $item) => $this->formatPengumuman($item))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar pengumuman berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $pengumuman->currentPage(),
                    'per_page' => $pengumuman->perPage(),
                    'total' => $pengumuman->total(),
                    'last_page' => $pengumuman->lastPage(),
                ],
            ], 200);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $storedPath = null;

        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menerbitkan atau menyusun pengumuman.');
            }

            $statusPublikasi = $request->filled('status_publikasi')
                ? trim((string) $request->input('status_publikasi'))
                : 'draft';

            $tglTerbit = $this->trimNullable($request->input('tgl_terbit'));
            if ($statusPublikasi === 'publish' && $tglTerbit === null) {
                $tglTerbit = now()->toDateString();
            }

            $judul = $this->trimNullable($request->input('judul'));
            $rawSlug = $this->trimNullable($request->input('slug'));
            $slug = $rawSlug !== null ? Str::slug($rawSlug) : null;

            $normalized = [
                'judul' => $judul,
                'slug' => $slug !== '' ? $slug : null,
                'ringkasan' => $this->trimNullable($request->input('ringkasan')),
                'isi' => $this->trimNullable($request->input('isi')),
                'status_publikasi' => $statusPublikasi,
                'tgl_terbit' => $tglTerbit,
                'gambar' => $request->file('gambar'),
            ];

            $validated = validator($normalized, [
                'judul' => ['required', 'string', 'min:3', 'max:200'],
                'slug' => ['nullable', 'string', 'max:220', Rule::unique('pengumuman', 'slug')],
                'ringkasan' => ['nullable', 'string', 'max:255'],
                'isi' => ['required', 'string', 'min:10', 'max:10000'],
                'status_publikasi' => ['required', 'string', Rule::in(self::STATUS_PUBLIKASI)],
                'tgl_terbit' => ['nullable', 'date_format:Y-m-d'],
                'gambar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            if (empty($validated['slug'])) {
                $validated['slug'] = $this->buatSlugUnik($validated['judul']);
            }

            if ($request->hasFile('gambar')) {
                $file = $request->file('gambar');
                $mimeType = (string) ($file->getMimeType() ?? '');
                if (! in_array($mimeType, self::MIME_DIIZINKAN, true)) {
                    throw ValidationException::withMessages([
                        'gambar' => ['Jenis berkas gambar pengumuman tidak diperkenankan. Gunakan format JPEG, PNG, atau WebP.'],
                    ]);
                }

                $ekstensi = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                $namaSimpan = (string) Str::uuid() . '.' . $ekstensi;
                $storedPath = $file->storeAs('pengumuman', $namaSimpan, self::DISK);

                if (! is_string($storedPath) || $storedPath === '') {
                    throw new \RuntimeException('Gagal menyimpan berkas gambar pengumuman.');
                }
            }

            $now = now();
            $pengumuman = DB::transaction(function () use ($actor, $validated, $storedPath, $now) {
                return Pengumuman::create([
                    'id_user' => (int) $actor->id_user,
                    'judul' => $validated['judul'],
                    'slug' => $validated['slug'],
                    'ringkasan' => $validated['ringkasan'],
                    'isi' => $validated['isi'],
                    'gambar' => $storedPath,
                    'status_publikasi' => $validated['status_publikasi'],
                    'tgl_terbit' => $validated['tgl_terbit'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });

            $pengumuman->load('penulis:id_user,nama_lengkap,email,role');

            return response()->json([
                'success' => true,
                'message' => 'Data pengumuman berhasil disimpan.',
                'data' => $this->formatPengumuman($pengumuman),
            ], 201);
        } catch (ValidationException $e) {
            $this->bersihkanBerkas([$storedPath]);
            return $this->responValidasiGagal($e);
        } catch (QueryException | \Throwable $e) {
            $this->bersihkanBerkas([$storedPath]);
            if ($e instanceof QueryException) {
                return $this->tanganiQueryException($e, 'Gagal menyimpan data pengumuman ke basis data.');
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan berkas gambar pengumuman.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian pengumuman.');
            }

            $pengumuman = $this->cariPengumumanAtauGagal($id);

            if ($actor->isPetugas() && ! $actor->isAdmin() && $pengumuman->status_publikasi !== 'publish') {
                return $this->forbiddenResponse('Petugas hanya diperkenankan melihat pengumuman yang telah dipublikasikan.');
            }

            $pengumuman->load('penulis:id_user,nama_lengkap,email,role');

            return response()->json([
                'success' => true,
                'message' => 'Rincian pengumuman berhasil dimuat.',
                'data' => $this->formatPengumuman($pengumuman),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data pengumuman tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $storedPath = null;
        $oldPath = null;

        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang memperbarui data pengumuman.');
            }

            $pengumuman = $this->cariPengumumanAtauGagal($id);
            $oldPath = $pengumuman->gambar;

            $payload = [];
            if ($request->has('judul')) {
                $payload['judul'] = $this->trimNullable($request->input('judul'));
            }
            if ($request->has('slug')) {
                $rawSlug = $this->trimNullable($request->input('slug'));
                $payload['slug'] = $rawSlug !== null ? Str::slug($rawSlug) : null;
                if ($payload['slug'] === '') {
                    $payload['slug'] = null;
                }
            }
            if ($request->has('ringkasan')) {
                $payload['ringkasan'] = $this->trimNullable($request->input('ringkasan'));
            }
            if ($request->has('isi')) {
                $payload['isi'] = $this->trimNullable($request->input('isi'));
            }
            if ($request->has('status_publikasi')) {
                $payload['status_publikasi'] = $this->trimNullable($request->input('status_publikasi'));
            }
            if ($request->has('tgl_terbit')) {
                $payload['tgl_terbit'] = $this->trimNullable($request->input('tgl_terbit'));
            }
            if ($request->hasFile('gambar')) {
                $payload['gambar'] = $request->file('gambar');
            }

            $rules = [];
            if (array_key_exists('judul', $payload)) {
                $rules['judul'] = ['required', 'string', 'min:3', 'max:200'];
            }
            if (array_key_exists('slug', $payload)) {
                $rules['slug'] = [
                    'nullable',
                    'string',
                    'max:220',
                    Rule::unique('pengumuman', 'slug')->ignore($pengumuman->id_pengumuman, 'id_pengumuman'),
                ];
            }
            if (array_key_exists('ringkasan', $payload)) {
                $rules['ringkasan'] = ['nullable', 'string', 'max:255'];
            }
            if (array_key_exists('isi', $payload)) {
                $rules['isi'] = ['required', 'string', 'min:10', 'max:10000'];
            }
            if (array_key_exists('status_publikasi', $payload)) {
                $rules['status_publikasi'] = ['required', 'string', Rule::in(self::STATUS_PUBLIKASI)];
            }
            if (array_key_exists('tgl_terbit', $payload)) {
                $rules['tgl_terbit'] = ['nullable', 'date_format:Y-m-d'];
            }
            if (array_key_exists('gambar', $payload)) {
                $rules['gambar'] = ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
            }

            if (empty($rules) && ! $request->boolean('hapus_gambar')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui.',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            if ($request->hasFile('gambar')) {
                $file = $request->file('gambar');
                $mimeType = (string) ($file->getMimeType() ?? '');
                if (! in_array($mimeType, self::MIME_DIIZINKAN, true)) {
                    throw ValidationException::withMessages([
                        'gambar' => ['Jenis berkas gambar pengumuman tidak diperkenankan. Gunakan format JPEG, PNG, atau WebP.'],
                    ]);
                }

                $ekstensi = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                $namaSimpan = (string) Str::uuid() . '.' . $ekstensi;
                $storedPath = $file->storeAs('pengumuman', $namaSimpan, self::DISK);

                if (! is_string($storedPath) || $storedPath === '') {
                    throw new \RuntimeException('Gagal menyimpan berkas gambar pengumuman.');
                }

                $validated['gambar'] = $storedPath;
            } elseif ($request->boolean('hapus_gambar')) {
                $validated['gambar'] = null;
            }

            $statusBaru = $validated['status_publikasi'] ?? $pengumuman->status_publikasi;
            if (
                $statusBaru === 'publish'
                && ! array_key_exists('tgl_terbit', $validated)
                && $pengumuman->tgl_terbit === null
            ) {
                $validated['tgl_terbit'] = now()->toDateString();
            }

            $validated['updated_at'] = now();

            DB::transaction(function () use ($pengumuman, $validated) {
                $pengumuman->update($validated);
            });

            if (array_key_exists('gambar', $validated) && $oldPath && $oldPath !== $validated['gambar']) {
                $this->bersihkanBerkas([$oldPath]);
            }

            $pengumuman->load('penulis:id_user,nama_lengkap,email,role');

            return response()->json([
                'success' => true,
                'message' => 'Data pengumuman berhasil diperbarui.',
                'data' => $this->formatPengumuman($pengumuman),
            ], 200);
        } catch (ModelNotFoundException) {
            $this->bersihkanBerkas([$storedPath]);
            return response()->json([
                'success' => false,
                'message' => 'Data pengumuman tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            $this->bersihkanBerkas([$storedPath]);
            return $this->responValidasiGagal($e);
        } catch (QueryException | \Throwable $e) {
            $this->bersihkanBerkas([$storedPath]);
            if ($e instanceof QueryException) {
                return $this->tanganiQueryException($e, 'Gagal memperbarui data pengumuman pada basis data.');
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui berkas gambar pengumuman.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus data pengumuman.');
            }

            $pengumuman = $this->cariPengumumanAtauGagal($id);
            $oldPath = $pengumuman->gambar;

            DB::transaction(function () use ($pengumuman) {
                $pengumuman->delete();
            });

            $this->bersihkanBerkas([$oldPath]);

            return response()->json([
                'success' => true,
                'message' => 'Data pengumuman berhasil dihapus.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data pengumuman tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus data pengumuman dari basis data.');
        }
    }

    private function buatSlugUnik(string $judul): string
    {
        $base = Str::slug($judul);
        if ($base === '') {
            $base = 'pengumuman';
        }

        $slug = $base;
        $counter = 2;

        while (Pengumuman::query()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $counter;
            $counter++;
        }

        return $slug;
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

    private function cariPengumumanAtauGagal(int $id): Pengumuman
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(Pengumuman::class, [$id]);
        }

        return Pengumuman::query()->findOrFail($id);
    }

    private function trimNullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function bersihkanBerkas(array $paths): void
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(self::DISK);

        foreach ($paths as $path) {
            if (is_string($path) && $path !== '' && $disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    private function formatPengumuman(Pengumuman $pengumuman): array
    {
        $urlGambar = null;
        if (! empty($pengumuman->gambar)) {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk(self::DISK);
            $urlGambar = $disk->url($pengumuman->gambar);
        }

        return [
            'id_pengumuman' => $pengumuman->id_pengumuman,
            'id_user' => $pengumuman->id_user,
            'judul' => $pengumuman->judul,
            'slug' => $pengumuman->slug,
            'ringkasan' => $pengumuman->ringkasan,
            'isi' => $pengumuman->isi,
            'gambar' => $pengumuman->gambar,
            'url_gambar' => $urlGambar,
            'status_publikasi' => $pengumuman->status_publikasi,
            'tgl_terbit' => optional($pengumuman->tgl_terbit)->toDateString(),
            'created_at' => optional($pengumuman->created_at)->toIso8601String(),
            'updated_at' => optional($pengumuman->updated_at)->toIso8601String(),
            'penulis' => $pengumuman->relationLoaded('penulis') && $pengumuman->penulis
                ? [
                    'id_user' => $pengumuman->penulis->id_user,
                    'nama_lengkap' => $pengumuman->penulis->nama_lengkap,
                    'email' => $pengumuman->penulis->email,
                    'role' => $pengumuman->penulis->role,
                ]
                : null,
        ];
    }

    private function namaAtribut(): array
    {
        return [
            'judul' => 'judul pengumuman',
            'slug' => 'slug pengumuman',
            'ringkasan' => 'ringkasan pengumuman',
            'isi' => 'isi pengumuman',
            'gambar' => 'gambar pengumuman',
            'status_publikasi' => 'status publikasi',
            'tgl_terbit' => 'tanggal terbit',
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
            'file' => 'Kolom :attribute harus berupa berkas yang sah.',
            'date_format' => 'Kolom :attribute harus memenuhi format tanggal YYYY-MM-DD.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'mimes' => 'Berkas :attribute harus berformat :values.',
            'gambar.max' => 'Ukuran berkas gambar pengumuman paling banyak 5 megabita.',
            'in' => 'Nilai kolom :attribute tidak termasuk dalam daftar pilihan yang sah.',
            'unique' => 'Nilai kolom :attribute sudah digunakan oleh pengumuman lain.',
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
                    'message' => 'Slug pengumuman sudah digunakan oleh data lain.',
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