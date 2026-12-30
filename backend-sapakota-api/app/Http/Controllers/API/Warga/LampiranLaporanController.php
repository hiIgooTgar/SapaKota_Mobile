<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\LampiranLaporan;
use App\Models\Laporan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class LampiranLaporanController extends Controller
{
    private const DEFAULT_DISK = 'public';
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
        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $idLaporan = $request->query('id_laporan');
        $jenisFile = trim((string) $request->query('jenis_file', ''));

        $query = LampiranLaporan::query()
            ->with('laporan:id_laporan,id_user,kode_laporan,judul,status')
            ->orderBy('id_laporan')
            ->orderBy('urutan')
            ->orderBy('id_lampiran');

        if ($idLaporan !== null && $idLaporan !== '') {
            $query->where('id_laporan', (int) $idLaporan);
        }

        if ($jenisFile !== '' && in_array($jenisFile, self::JENIS_FILE_TERSEDIA, true)) {
            $query->where('jenis_file', $jenisFile);
        }

        $items = $query->paginate($perPage);

        $formatted = collect($items->items())
            ->map(fn(LampiranLaporan $item) => $this->formatLampiran($item))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar lampiran laporan berhasil dimuat.',
            'data' => $formatted,
            'meta' => [
                'current_page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
                'last_page' => $items->lastPage(),
            ],
        ], Response::HTTP_OK);
    }

    public function show(int $id): JsonResponse
    {
        $lampiran = LampiranLaporan::query()
            ->with('laporan:id_laporan,id_user,kode_laporan,judul,status')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Detail lampiran laporan berhasil dimuat.',
            'data' => $this->formatLampiran($lampiran),
        ], Response::HTTP_OK);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'id_laporan' => ['required', 'integer', Rule::exists('laporan', 'id_laporan')],
                'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm,pdf,doc,docx', 'max:20480'],
                'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
                'durasi_detik' => ['nullable', 'integer', 'min:1', 'max:3600'],
                'urutan' => ['nullable', 'integer', 'min:1'],
            ],
            $this->pesanValidasi()
        );

        $laporan = Laporan::findOrFail((int) $validated['id_laporan']);
        $user = $request->user();

        if ((int) $laporan->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang menambahkan lampiran pada laporan milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($laporan->status !== 'menunggu') {
            return response()->json([
                'success' => false,
                'error_code' => 'REPORT_LOCKED',
                'message' => 'Lampiran tidak dapat ditambahkan karena laporan telah diverifikasi atau sedang diproses.',
            ], Response::HTTP_CONFLICT);
        }

        $jumlahSaatIni = (int) LampiranLaporan::where('id_laporan', $laporan->id_laporan)->count();
        if ($jumlahSaatIni >= self::MAX_LAMPIRAN_PER_LAPORAN) {
            return response()->json([
                'success' => false,
                'error_code' => 'MAX_ATTACHMENTS_REACHED',
                'message' => 'Jumlah lampiran pada satu laporan maksimal ' . self::MAX_LAMPIRAN_PER_LAPORAN . ' berkas.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $disk = self::DEFAULT_DISK;
        $storedPaths = [];

        try {
            $lampiran = DB::transaction(function () use ($request, $validated, $laporan, $disk, &$storedPaths) {
                $uploaded = $request->file('file');
                $mimeType = (string) $uploaded->getMimeType();

                if (! in_array($mimeType, self::MIME_DIIZINKAN, true)) {
                    throw ValidationException::withMessages([
                        'file' => ['Jenis berkas lampiran tidak diperkenankan. Gunakan format JPEG, PNG, WebP, MP4, MOV, WebM, PDF, atau DOC/DOCX.'],
                    ]);
                }

                $folder = "lampiran/laporan/{$laporan->id_laporan}";
                $jenisFile = $this->deteksiJenisFile($mimeType);
                $urutan = isset($validated['urutan'])
                    ? (int) $validated['urutan']
                    : ((int) LampiranLaporan::where('id_laporan', $laporan->id_laporan)->max('urutan')) + 1;

                $thumbnailPath = null;
                if ($request->hasFile('thumbnail')) {
                    $thumbnailPath = $this->simpanBerkas($request->file('thumbnail'), "{$folder}/thumbs", 'thumb_', $disk);
                    $storedPaths[] = [$disk, $thumbnailPath];
                }

                $path = $this->simpanBerkas($uploaded, $folder, 'bukti_', $disk);
                $storedPaths[] = [$disk, $path];

                return LampiranLaporan::create([
                    'id_laporan' => $laporan->id_laporan,
                    'disk' => $disk,
                    'nama_file' => Str::limit(trim($uploaded->getClientOriginalName()), 255, ''),
                    'path_file' => $path,
                    'thumbnail' => $thumbnailPath,
                    'mime_type' => $mimeType,
                    'jenis_file' => $jenisFile,
                    'ukuran_file' => (int) $uploaded->getSize(),
                    'durasi_detik' => ($jenisFile === 'video' && isset($validated['durasi_detik']))
                        ? (int) $validated['durasi_detik']
                        : null,
                    'urutan' => $urutan,
                    'created_at' => now(),
                ]);
            });
        } catch (\Throwable $e) {
            $this->bersihkanBerkas($storedPaths);
            throw $e;
        }

        return response()->json([
            'success' => true,
            'message' => 'Lampiran laporan berhasil ditambahkan.',
            'data' => $this->formatLampiran($lampiran),
        ], Response::HTTP_CREATED);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $lampiran = LampiranLaporan::with('laporan')->findOrFail($id);
        $user = $request->user();
        $laporan = $lampiran->laporan;

        if (! $laporan || (int) $laporan->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang mengubah lampiran pada laporan milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($laporan->status !== 'menunggu') {
            return response()->json([
                'success' => false,
                'error_code' => 'REPORT_LOCKED',
                'message' => 'Lampiran tidak dapat diubah karena laporan telah diverifikasi atau sedang diproses.',
            ], Response::HTTP_CONFLICT);
        }

        $validated = $request->validate(
            [
                'urutan' => ['sometimes', 'required', 'integer', 'min:1'],
                'nama_file' => ['sometimes', 'required', 'string', 'max:255'],
                'durasi_detik' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3600'],
                'thumbnail' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ],
            $this->pesanValidasi()
        );

        $disk = $lampiran->disk ?: self::DEFAULT_DISK;
        $thumbnailLama = $lampiran->thumbnail;
        $thumbnailBaru = null;

        if (array_key_exists('urutan', $validated)) {
            $lampiran->urutan = (int) $validated['urutan'];
        }
        if (array_key_exists('nama_file', $validated)) {
            $lampiran->nama_file = trim($validated['nama_file']);
        }
        if (array_key_exists('durasi_detik', $validated)) {
            $lampiran->durasi_detik = $validated['durasi_detik'] !== null ? (int) $validated['durasi_detik'] : null;
        }
        if ($request->hasFile('thumbnail')) {
            $thumbnailBaru = $this->simpanBerkas($request->file('thumbnail'), "lampiran/laporan/{$lampiran->id_laporan}/thumbs", 'thumb_', $disk);
            $lampiran->thumbnail = $thumbnailBaru;
        }

        $lampiran->save();

        if ($thumbnailBaru && $thumbnailLama) {
            $this->bersihkanBerkas([[$disk, $thumbnailLama]]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Lampiran laporan berhasil diperbarui.',
            'data' => $this->formatLampiran($lampiran->fresh()),
        ], Response::HTTP_OK);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $lampiran = LampiranLaporan::with('laporan')->findOrFail($id);
        $user = $request->user();
        $laporan = $lampiran->laporan;

        if (! $laporan || (int) $laporan->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang menghapus lampiran pada laporan milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($laporan->status !== 'menunggu') {
            return response()->json([
                'success' => false,
                'error_code' => 'REPORT_LOCKED',
                'message' => 'Lampiran tidak dapat dihapus karena laporan telah diverifikasi atau sedang diproses.',
            ], Response::HTTP_CONFLICT);
        }

        $disk = $lampiran->disk ?: self::DEFAULT_DISK;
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
        ], Response::HTTP_OK);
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

    private function bersihkanBerkas(array $items): void
    {
        foreach ($items as [$disk, $path]) {
            if (is_string($path) && $path !== '' && Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
    }

    private function formatLampiran(LampiranLaporan $lampiran): array
    {
        $data = [
            'id_lampiran' => $lampiran->id_lampiran,
            'id_laporan' => $lampiran->id_laporan,
            'disk' => $lampiran->disk ?: self::DEFAULT_DISK,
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

        if ($lampiran->relationLoaded('laporan') && $lampiran->laporan) {
            $data['laporan'] = [
                'id_laporan' => $lampiran->laporan->id_laporan,
                'id_user' => $lampiran->laporan->id_user,
                'kode_laporan' => $lampiran->laporan->kode_laporan,
                'judul' => $lampiran->laporan->judul,
                'status' => $lampiran->laporan->status,
            ];
        }

        return $data;
    }

    private function pesanValidasi(): array
    {
        return [
            'id_laporan.required' => 'Kolom laporan rujukan wajib diisi.',
            'id_laporan.integer' => 'Kolom laporan rujukan harus berupa bilangan bulat.',
            'id_laporan.exists' => 'Laporan rujukan tidak ditemukan dalam basis data.',

            'file.required' => 'Berkas lampiran wajib diunggah.',
            'file.file' => 'Input lampiran harus berupa berkas yang sah.',
            'file.mimes' => 'Format berkas lampiran harus berupa JPG, JPEG, PNG, WEBP, MP4, MOV, WEBM, PDF, DOC, atau DOCX.',
            'file.max' => 'Ukuran berkas lampiran maksimal adalah 20480 kilobita (20 MB).',

            'nama_file.required' => 'Kolom nama berkas wajib diisi apabila disertakan.',
            'nama_file.string' => 'Kolom nama berkas harus berupa teks.',
            'nama_file.max' => 'Kolom nama berkas maksimal terdiri atas :max karakter.',

            'thumbnail.required' => 'Gambar pratinjau wajib diunggah apabila disertakan.',
            'thumbnail.image' => 'Gambar pratinjau harus berupa berkas gambar yang sah.',
            'thumbnail.mimes' => 'Format gambar pratinjau harus berupa JPG, JPEG, PNG, atau WEBP.',
            'thumbnail.max' => 'Ukuran gambar pratinjau maksimal adalah 2048 kilobita (2 MB).',

            'durasi_detik.integer' => 'Kolom durasi video harus berupa bilangan bulat.',
            'durasi_detik.min' => 'Kolom durasi video minimal bernilai :min detik.',
            'durasi_detik.max' => 'Kolom durasi video maksimal bernilai :max detik.',

            'urutan.required' => 'Kolom urutan lampiran wajib diisi apabila disertakan.',
            'urutan.integer' => 'Kolom urutan lampiran harus berupa bilangan bulat.',
            'urutan.min' => 'Kolom urutan lampiran minimal bernilai :min.',
        ];
    }
}