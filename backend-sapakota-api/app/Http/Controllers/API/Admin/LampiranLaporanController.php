<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\LampiranLaporan;
use App\Models\Laporan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LampiranLaporanController extends Controller
{
    private const DISK = 'public';
    private const MAX_LAMPIRAN_PER_LAPORAN = 5;

    private const JENIS_FILE_TERSEDIA = [
        'foto',
        'video',
        'dokumen',
        'lainnya',
    ];

    private const MIME_DIIZINKAN = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'video/mp4',
        'video/quicktime',
        'video/webm',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public function index(Request $request): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar lampiran laporan.');
            }

            $validated = validator($request->all(), [
                'id_laporan' => ['nullable', 'integer', 'exists:laporan,id_laporan'],
                'jenis_file' => ['nullable', 'string', Rule::in(self::JENIS_FILE_TERSEDIA)],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = LampiranLaporan::query()
                ->with([
                    'laporan:id_laporan,client_uuid,kode_laporan,judul,status,id_kategori',
                    'laporan.kategori:id_kategori,id_instansi,nama_kategori',
                ])
                ->orderBy('id_laporan')
                ->orderBy('urutan')
                ->orderBy('id_lampiran');

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                if (empty($actor->id_instansi)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $idInstansi = (int) $actor->id_instansi;
                    $query->whereHas('laporan.kategori', function (Builder $q) use ($idInstansi) {
                        $q->where('id_instansi', $idInstansi);
                    });
                }
            }

            if (! empty($validated['id_laporan'])) {
                $idLaporan = (int) $validated['id_laporan'];
                $laporan = Laporan::query()->with('kategori:id_kategori,id_instansi')->find($idLaporan);
                if ($laporan && ! $this->dapatMengaksesLaporan($actor, $laporan)) {
                    return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses lampiran laporan di luar instansi Anda.');
                }
                $query->where('id_laporan', $idLaporan);
            }

            if (! empty($validated['jenis_file'])) {
                $query->where('jenis_file', $validated['jenis_file']);
            }

            $lampiran = $query->paginate($perPage);

            $items = collect($lampiran->items())
                ->map(fn(LampiranLaporan $item) => $this->formatLampiran($item))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar lampiran laporan berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $lampiran->currentPage(),
                    'per_page' => $lampiran->perPage(),
                    'total' => $lampiran->total(),
                    'last_page' => $lampiran->lastPage(),
                ],
            ], 200);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $storedPaths = [];

        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengunggah lampiran laporan.');
            }

            $files = $this->ekstrakBerkasUnggahan($request);

            $validated = validator([
                'id_laporan' => $request->filled('id_laporan') ? (int) $request->input('id_laporan') : null,
                'urutan' => $request->filled('urutan') ? (int) $request->input('urutan') : null,
                'durasi_detik' => $request->filled('durasi_detik') ? $request->input('durasi_detik') : null,
                'thumbnail' => $request->file('thumbnail'),
                'files' => $files,
            ], [
                'id_laporan' => ['required', 'integer', 'exists:laporan,id_laporan'],
                'urutan' => ['nullable', 'integer', 'min:1', 'max:999'],
                'durasi_detik' => ['nullable', 'integer', 'min:1', 'max:3600'],
                'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
                'files' => ['required', 'array', 'min:1', 'max:5'],
                'files.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm,pdf,doc,docx', 'max:20480'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            /** @var Laporan $laporan */
            $laporan = Laporan::query()->with('kategori:id_kategori,id_instansi')->findOrFail($validated['id_laporan']);

            if (! $this->dapatMengaksesLaporan($actor, $laporan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengunggah lampiran pada laporan di luar instansi Anda.');
            }

            $jumlahSaatIni = (int) LampiranLaporan::query()
                ->where('id_laporan', $laporan->id_laporan)
                ->count();

            if (($jumlahSaatIni + count($files)) > self::MAX_LAMPIRAN_PER_LAPORAN) {
                return response()->json([
                    'success' => false,
                    'message' => 'Jumlah total lampiran pada satu laporan maksimal ' . self::MAX_LAMPIRAN_PER_LAPORAN . ' berkas.',
                ], 422);
            }

            $urutanBerikutnya = $validated['urutan']
                ?? ((int) LampiranLaporan::query()->where('id_laporan', $laporan->id_laporan)->max('urutan')) + 1;

            $thumbnailPath = null;
            if ($request->hasFile('thumbnail')) {
                $thumbnailPath = $this->simpanBerkas($request->file('thumbnail'), "lampiran/laporan/{$laporan->id_laporan}/thumbs", 'thumb_', self::DISK);
                $storedPaths[] = [self::DISK, $thumbnailPath];
            }

            $created = DB::transaction(function () use ($files, $laporan, $urutanBerikutnya, $validated, $thumbnailPath, &$storedPaths) {
                $records = [];
                $urutanSaatIni = $urutanBerikutnya;

                /** @var UploadedFile $file */
                foreach ($files as $index => $file) {
                    $mimeType = (string) ($file->getMimeType() ?? '');
                    if (! in_array($mimeType, self::MIME_DIIZINKAN, true)) {
                        throw ValidationException::withMessages([
                            'files' => ['Jenis berkas lampiran tidak diperkenankan. Gunakan format JPEG, PNG, WebP, MP4, MOV, WebM, PDF, atau DOC/DOCX.'],
                        ]);
                    }

                    $jenisFile = $this->deteksiJenisFile($mimeType);
                    $pathFile = $this->simpanBerkas($file, "lampiran/laporan/{$laporan->id_laporan}", 'bukti_', self::DISK);
                    $storedPaths[] = [self::DISK, $pathFile];

                    $namaAsli = Str::limit(trim($file->getClientOriginalName()), 255, '');
                    $records[] = LampiranLaporan::create([
                        'id_laporan' => $laporan->id_laporan,
                        'disk' => self::DISK,
                        'nama_file' => $namaAsli !== '' ? $namaAsli : basename($pathFile),
                        'path_file' => $pathFile,
                        'thumbnail' => $index === 0 ? $thumbnailPath : null,
                        'mime_type' => $mimeType,
                        'jenis_file' => $jenisFile,
                        'ukuran_file' => (int) $file->getSize(),
                        'durasi_detik' => ($jenisFile === 'video' && $index === 0 && isset($validated['durasi_detik']))
                            ? (int) $validated['durasi_detik']
                            : null,
                        'urutan' => $urutanSaatIni,
                        'created_at' => now(),
                    ]);

                    $urutanSaatIni++;
                }

                return $records;
            });

            $formatted = collect($created)->map(fn(LampiranLaporan $item) => $this->formatLampiran($item))->values();

            return response()->json([
                'success' => true,
                'message' => 'Lampiran laporan berhasil diunggah.',
                'data' => count($formatted) === 1 ? $formatted->first() : $formatted,
            ], 201);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data laporan rujukan tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            $this->bersihkanBerkas($storedPaths);
            return $this->responValidasiGagal($e);
        } catch (QueryException | \Throwable $e) {
            $this->bersihkanBerkas($storedPaths);
            if ($e instanceof QueryException) {
                return $this->tanganiQueryException($e, 'Gagal menyimpan metadata lampiran laporan ke basis data.');
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan berkas lampiran laporan.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian lampiran laporan.');
            }

            $lampiran = $this->cariLampiranAtauGagal($id);
            $lampiran->load('laporan.kategori:id_kategori,id_instansi');

            if (! $lampiran->laporan || ! $this->dapatMengaksesLaporan($actor, $lampiran->laporan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses lampiran di luar instansi Anda.');
            }

            return response()->json([
                'success' => true,
                'message' => 'Rincian lampiran laporan berhasil dimuat.',
                'data' => $this->formatLampiran($lampiran),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data lampiran laporan tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $thumbnailBaru = null;

        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang memperbarui lampiran laporan.');
            }

            $lampiran = $this->cariLampiranAtauGagal($id);
            $lampiran->load('laporan.kategori:id_kategori,id_instansi');

            if (! $lampiran->laporan || ! $this->dapatMengaksesLaporan($actor, $lampiran->laporan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk memperbarui lampiran di luar instansi Anda.');
            }

            $payload = [];
            $rules = [];

            if ($request->has('urutan')) {
                $payload['urutan'] = $request->input('urutan');
                $rules['urutan'] = ['required', 'integer', 'min:1', 'max:999'];
            }
            if ($request->has('durasi_detik')) {
                $payload['durasi_detik'] = $request->filled('durasi_detik') ? $request->input('durasi_detik') : null;
                $rules['durasi_detik'] = ['nullable', 'integer', 'min:1', 'max:3600'];
            }
            if ($request->has('nama_file') && $actor->isAdmin()) {
                $nama = is_string($request->input('nama_file')) ? trim($request->input('nama_file')) : null;
                $payload['nama_file'] = $nama === '' ? null : $nama;
                $rules['nama_file'] = ['required', 'string', 'min:1', 'max:255'];
            }
            if ($request->has('jenis_file') && $actor->isAdmin()) {
                $payload['jenis_file'] = is_string($request->input('jenis_file')) ? trim($request->input('jenis_file')) : null;
                $rules['jenis_file'] = ['required', 'string', Rule::in(self::JENIS_FILE_TERSEDIA)];
            }
            if ($request->hasFile('thumbnail')) {
                $payload['thumbnail'] = $request->file('thumbnail');
                $rules['thumbnail'] = ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas metadata yang sah untuk diperbarui sesuai kewenangan peran Anda.',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            $thumbnailLama = $lampiran->thumbnail;
            $diskLama = $lampiran->disk ?: self::DISK;

            if ($request->hasFile('thumbnail')) {
                $thumbnailBaru = $this->simpanBerkas($request->file('thumbnail'), "lampiran/laporan/{$lampiran->id_laporan}/thumbs", 'thumb_', $diskLama);
                $validated['thumbnail'] = $thumbnailBaru;
            }

            DB::transaction(function () use ($lampiran, $validated) {
                $lampiran->update($validated);
            });

            if ($thumbnailBaru && $thumbnailLama) {
                $this->bersihkanBerkas([[$diskLama, $thumbnailLama]]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Metadata lampiran laporan berhasil diperbarui.',
                'data' => $this->formatLampiran($lampiran),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data lampiran laporan tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            if ($thumbnailBaru) {
                $this->bersihkanBerkas([[self::DISK, $thumbnailBaru]]);
            }
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            if ($thumbnailBaru) {
                $this->bersihkanBerkas([[self::DISK, $thumbnailBaru]]);
            }
            return $this->tanganiQueryException($e, 'Gagal memperbarui metadata lampiran laporan.');
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus lampiran laporan.');
            }

            $lampiran = $this->cariLampiranAtauGagal($id);
            $disk = $lampiran->disk ?: self::DISK;
            $toDelete = [[$disk, $lampiran->path_file]];
            if (! empty($lampiran->thumbnail)) {
                $toDelete[] = [$disk, $lampiran->thumbnail];
            }

            DB::transaction(function () use ($lampiran) {
                $lampiran->delete();
            });

            $this->bersihkanBerkas($toDelete);

            return response()->json([
                'success' => true,
                'message' => 'Lampiran laporan berhasil dihapus.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data lampiran laporan tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus lampiran laporan dari basis data.');
        }
    }

    private function simpanBerkas(UploadedFile $berkas, string $folder, string $awalan, string $disk): string
    {
        $nama = $awalan . Str::random(24) . '.' . ($berkas->extension() ?: 'bin');
        $path = $berkas->storeAs($folder, $nama, $disk);

        if ($path === false) {
            throw new RuntimeException('Berkas lampiran gagal disimpan.');
        }

        return $path;
    }

    private function deteksiJenisFile(string $mimeType): string
    {
        if (Str::startsWith($mimeType, 'image/')) {
            return 'foto';
        }
        if (Str::startsWith($mimeType, 'video/')) {
            return 'video';
        }
        if (in_array($mimeType, [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ], true)) {
            return 'dokumen';
        }

        return 'lainnya';
    }

    private function ekstrakBerkasUnggahan(Request $request): array
    {
        if ($request->hasFile('files')) {
            $incoming = $request->file('files');
            return is_array($incoming) ? $incoming : [$incoming];
        }

        if ($request->hasFile('file')) {
            return [$request->file('file')];
        }

        return [];
    }

    private function bersihkanBerkas(array $items): void
    {
        foreach ($items as $item) {
            [$disk, $path] = is_array($item) ? $item : [self::DISK, $item];
            if (is_string($path) && $path !== '' && Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
    }

    private function isAdminOrPetugas(?User $actor): bool
    {
        return $actor !== null && ($actor->isAdmin() || $actor->isPetugas());
    }

    private function dapatMengaksesLaporan(User $actor, Laporan $laporan): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }

        if ($actor->isPetugas()) {
            if (empty($actor->id_instansi)) {
                return false;
            }

            $laporan->loadMissing('kategori:id_kategori,id_instansi');
            return (int) optional($laporan->kategori)->id_instansi === (int) $actor->id_instansi;
        }

        return false;
    }

    private function forbiddenResponse(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], 403);
    }

    private function cariLampiranAtauGagal(int $id): LampiranLaporan
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(LampiranLaporan::class, [$id]);
        }

        return LampiranLaporan::query()->findOrFail($id);
    }

    private function formatLampiran(LampiranLaporan $lampiran): array
    {
        return [
            'id_lampiran' => $lampiran->id_lampiran,
            'id_laporan' => $lampiran->id_laporan,
            'disk' => $lampiran->disk ?: self::DISK,
            'nama_file' => $lampiran->nama_file,
            'path_file' => $lampiran->path_file,
            'url_file' => $lampiran->resolveFileUrl(),
            'thumbnail' => $lampiran->thumbnail,
            'url_thumbnail' => $lampiran->resolveThumbnailUrl(),
            'mime_type' => $lampiran->mime_type,
            'jenis_file' => $lampiran->jenis_file,
            'ukuran_file' => (int) $lampiran->ukuran_file,
            'durasi_detik' => $lampiran->durasi_detik !== null ? (int) $lampiran->durasi_detik : null,
            'urutan' => (int) $lampiran->urutan,
            'created_at' => optional($lampiran->created_at)->toIso8601String(),
        ];
    }

    private function namaAtribut(): array
    {
        return [
            'id_laporan' => 'data laporan',
            'nama_file' => 'nama berkas',
            'jenis_file' => 'jenis berkas',
            'thumbnail' => 'gambar pratinjau',
            'durasi_detik' => 'durasi video',
            'urutan' => 'urutan lampiran',
            'files' => 'berkas lampiran',
            'files.*' => 'berkas lampiran',
            'per_page' => 'jumlah data per halaman',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'array' => 'Kolom :attribute harus berupa daftar berkas.',
            'file' => 'Kolom :attribute harus berupa berkas yang sah.',
            'image' => 'Kolom :attribute harus berupa berkas gambar yang sah.',
            'integer' => 'Kolom :attribute harus berupa bilangan bulat.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'in' => 'Nilai kolom :attribute harus bernilai foto, video, dokumen, atau lainnya.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'min.array' => 'Kolom :attribute sekurang-kurangnya memuat :min berkas.',
            'max.array' => 'Kolom :attribute paling banyak memuat :max berkas.',
            'mimes' => 'Berkas :attribute harus berformat :values.',
            'files.*.max' => 'Ukuran setiap berkas lampiran paling banyak 20 megabita.',
            'thumbnail.max' => 'Ukuran gambar pratinjau paling banyak 2 megabita.',
            'exists' => 'Data rujukan pada kolom :attribute tidak ditemukan dalam basis data.',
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