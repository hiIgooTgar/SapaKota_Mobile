<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\LampiranStatusLog;
use App\Models\StatusLog;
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

class LampiranStatusLogController extends Controller
{
    private const DISK = 'public';
    private const MAX_LAMPIRAN_PER_LOG = 5;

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
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar lampiran riwayat status.');
            }

            $validated = validator($request->all(), [
                'id_log' => ['nullable', 'integer', 'exists:status_log,id_log'],
                'jenis_file' => ['nullable', 'string', Rule::in(self::JENIS_FILE_TERSEDIA)],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = LampiranStatusLog::query()
                ->with([
                    'statusLog:id_log,id_laporan,id_pengubah,sumber_perubahan,status_lama,status_baru,created_at',
                    'statusLog.laporan:id_laporan,client_uuid,kode_laporan,judul,status,id_kategori',
                    'statusLog.laporan.kategori:id_kategori,id_instansi,nama_kategori',
                ])
                ->orderByDesc('id_lampiran');

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                if (empty($actor->id_instansi)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $idInstansi = (int) $actor->id_instansi;
                    $query->whereHas('statusLog.laporan.kategori', function (Builder $q) use ($idInstansi) {
                        $q->where('id_instansi', $idInstansi);
                    });
                }
            }

            if (! empty($validated['id_log'])) {
                $idLog = (int) $validated['id_log'];
                $log = StatusLog::query()->with('laporan.kategori:id_kategori,id_instansi')->find($idLog);
                if ($log && ! $this->dapatMengaksesLog($actor, $log)) {
                    return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses lampiran riwayat status di luar instansi Anda.');
                }
                $query->where('id_log', $idLog);
            }

            if (! empty($validated['jenis_file'])) {
                $query->where('jenis_file', $validated['jenis_file']);
            }

            $lampiran = $query->paginate($perPage);

            $items = collect($lampiran->items())
                ->map(fn(LampiranStatusLog $item) => $this->formatLampiran($item))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar lampiran riwayat status berhasil dimuat.',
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
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengunggah lampiran riwayat status.');
            }

            $files = $this->ekstrakBerkasUnggahan($request);

            $validated = validator([
                'id_log' => $request->filled('id_log') ? (int) $request->input('id_log') : null,
                'files' => $files,
            ], [
                'id_log' => ['required', 'integer', 'exists:status_log,id_log'],
                'files' => ['required', 'array', 'min:1', 'max:5'],
                'files.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm,pdf,doc,docx', 'max:20480'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            /** @var StatusLog $log */
            $log = StatusLog::query()->with('laporan.kategori:id_kategori,id_instansi')->findOrFail($validated['id_log']);

            if (! $this->dapatMengaksesLog($actor, $log)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengunggah lampiran pada riwayat status di luar instansi Anda.');
            }

            $jumlahSaatIni = (int) LampiranStatusLog::query()
                ->where('id_log', $log->id_log)
                ->count();

            if (($jumlahSaatIni + count($files)) > self::MAX_LAMPIRAN_PER_LOG) {
                return response()->json([
                    'success' => false,
                    'message' => 'Jumlah total lampiran pada satu riwayat status maksimal ' . self::MAX_LAMPIRAN_PER_LOG . ' berkas.',
                ], 422);
            }

            $created = DB::transaction(function () use ($files, $log, &$storedPaths) {
                $records = [];

                /** @var UploadedFile $file */
                foreach ($files as $file) {
                    $mimeType = (string) ($file->getMimeType() ?? '');
                    if (! in_array($mimeType, self::MIME_DIIZINKAN, true)) {
                        throw ValidationException::withMessages([
                            'files' => ['Jenis berkas lampiran tidak diperkenankan. Gunakan format JPEG, PNG, WebP, MP4, MOV, WebM, PDF, atau DOC/DOCX.'],
                        ]);
                    }

                    $jenisFile = $this->deteksiJenisFile($mimeType);
                    $ekstensi = strtolower($file->getClientOriginalExtension() ?: 'bin');
                    $namaSimpan = (string) Str::uuid() . '.' . $ekstensi;
                    $folder = 'lampiran-status-log/' . $log->id_log;
                    $pathFile = $file->storeAs($folder, $namaSimpan, self::DISK);

                    if (! is_string($pathFile) || $pathFile === '') {
                        throw new \RuntimeException('Gagal menyimpan berkas ke media penyimpanan.');
                    }

                    $storedPaths[] = [self::DISK, $pathFile];

                    $namaAsli = Str::limit(trim($file->getClientOriginalName()), 255, '');
                    $records[] = LampiranStatusLog::create([
                        'id_log' => $log->id_log,
                        'disk' => self::DISK,
                        'nama_file' => $namaAsli !== '' ? $namaAsli : $namaSimpan,
                        'path_file' => $pathFile,
                        'mime_type' => $mimeType,
                        'jenis_file' => $jenisFile,
                        'ukuran_file' => (int) $file->getSize(),
                        'created_at' => now(),
                    ]);
                }

                return $records;
            });

            $formatted = collect($created)->map(fn(LampiranStatusLog $item) => $this->formatLampiran($item))->values();

            return response()->json([
                'success' => true,
                'message' => 'Lampiran riwayat status berhasil diunggah.',
                'data' => count($formatted) === 1 ? $formatted->first() : $formatted,
            ], 201);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data riwayat status rujukan tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            $this->bersihkanBerkas($storedPaths);
            return $this->responValidasiGagal($e);
        } catch (QueryException | \Throwable $e) {
            $this->bersihkanBerkas($storedPaths);
            if ($e instanceof QueryException) {
                return $this->tanganiQueryException($e, 'Gagal menyimpan metadata lampiran riwayat status ke basis data.');
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan berkas lampiran riwayat status.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian lampiran riwayat status.');
            }

            $lampiran = $this->cariLampiranAtauGagal($id);
            $lampiran->load('statusLog.laporan.kategori:id_kategori,id_instansi');

            if (! $lampiran->statusLog || ! $this->dapatMengaksesLog($actor, $lampiran->statusLog)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses lampiran riwayat status di luar instansi Anda.');
            }

            return response()->json([
                'success' => true,
                'message' => 'Rincian lampiran riwayat status berhasil dimuat.',
                'data' => $this->formatLampiran($lampiran),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data lampiran riwayat status tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang memperbarui metadata lampiran riwayat status.');
            }

            $lampiran = $this->cariLampiranAtauGagal($id);

            $payload = [];
            $rules = [];

            if ($request->has('nama_file')) {
                $namaFile = is_string($request->input('nama_file')) ? trim($request->input('nama_file')) : null;
                $payload['nama_file'] = $namaFile === '' ? null : $namaFile;
                $rules['nama_file'] = ['required', 'string', 'min:1', 'max:255'];
            }

            if ($request->has('jenis_file')) {
                $payload['jenis_file'] = is_string($request->input('jenis_file')) ? trim($request->input('jenis_file')) : null;
                $rules['jenis_file'] = ['required', 'string', Rule::in(self::JENIS_FILE_TERSEDIA)];
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas metadata yang sah untuk diperbarui (nama_file atau jenis_file).',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            DB::transaction(function () use ($lampiran, $validated) {
                $lampiran->update($validated);
            });

            return response()->json([
                'success' => true,
                'message' => 'Metadata lampiran riwayat status berhasil diperbarui.',
                'data' => $this->formatLampiran($lampiran),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data lampiran riwayat status tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal memperbarui metadata lampiran riwayat status.');
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus lampiran riwayat status.');
            }

            $lampiran = $this->cariLampiranAtauGagal($id);
            $disk = $lampiran->disk ?: self::DISK;
            $pathFile = $lampiran->path_file;

            DB::transaction(function () use ($lampiran) {
                $lampiran->delete();
            });

            $this->bersihkanBerkas([[$disk, $pathFile]]);

            return response()->json([
                'success' => true,
                'message' => 'Lampiran riwayat status berhasil dihapus.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data lampiran riwayat status tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus lampiran riwayat status dari basis data.');
        }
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

    private function dapatMengaksesLog(User $actor, StatusLog $log): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }

        if ($actor->isPetugas()) {
            if (empty($actor->id_instansi)) {
                return false;
            }

            $log->loadMissing('laporan.kategori:id_kategori,id_instansi');
            return (int) optional(optional($log->laporan)->kategori)->id_instansi === (int) $actor->id_instansi;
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

    private function cariLampiranAtauGagal(int $id): LampiranStatusLog
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(LampiranStatusLog::class, [$id]);
        }

        return LampiranStatusLog::query()->findOrFail($id);
    }

    private function formatLampiran(LampiranStatusLog $lampiran): array
    {
        return [
            'id_lampiran' => $lampiran->id_lampiran,
            'id_log' => $lampiran->id_log,
            'disk' => $lampiran->disk ?: self::DISK,
            'nama_file' => $lampiran->nama_file,
            'path_file' => $lampiran->path_file,
            'url_file' => $lampiran->resolveFileUrl(),
            'mime_type' => $lampiran->mime_type,
            'jenis_file' => $lampiran->jenis_file,
            'ukuran_file' => (int) $lampiran->ukuran_file,
            'created_at' => optional($lampiran->created_at)->toIso8601String(),
        ];
    }

    private function namaAtribut(): array
    {
        return [
            'id_log' => 'riwayat perubahan status',
            'nama_file' => 'nama berkas',
            'jenis_file' => 'jenis berkas',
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