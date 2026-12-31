<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Laporan;
use App\Models\StatusLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StatusLogController extends Controller
{
    private const STATUS_TERSEDIA = [
        'menunggu',
        'diverifikasi',
        'diproses',
        'selesai',
        'ditolak',
    ];

    public function index(Request $request): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses riwayat status laporan.');
            }

            $validated = validator($request->all(), [
                'id_laporan' => ['nullable', 'integer', 'exists:laporan,id_laporan'],
                'sumber_perubahan' => ['nullable', 'string', Rule::in(['admin', 'petugas', 'system'])],
                'status_baru' => ['nullable', 'string', Rule::in(self::STATUS_TERSEDIA)],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = StatusLog::query()
                ->with([
                    'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                    'laporan.kategori:id_kategori,id_instansi,nama_kategori',
                    'pengubah:id_user,nama_lengkap,email,role,id_instansi',
                ])
                ->withCount('lampiran')
                ->orderByDesc('created_at')
                ->orderByDesc('id_log');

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
                    return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses riwayat status laporan di luar instansi Anda.');
                }
                $query->where('id_laporan', $idLaporan);
            }

            if (! empty($validated['sumber_perubahan'])) {
                $query->where('sumber_perubahan', $validated['sumber_perubahan']);
            }

            if (! empty($validated['status_baru'])) {
                $query->where('status_baru', $validated['status_baru']);
            }

            $logs = $query->paginate($perPage);

            $items = collect($logs->items())
                ->map(fn(StatusLog $log) => $this->formatLog($log, includeCounts: true))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar riwayat status laporan berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $logs->currentPage(),
                    'per_page' => $logs->perPage(),
                    'total' => $logs->total(),
                    'last_page' => $logs->lastPage(),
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
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mencatat perubahan status laporan.');
            }

            $normalized = [
                'id_laporan' => $request->filled('id_laporan') ? (int) $request->input('id_laporan') : null,
                'status_baru' => is_string($request->input('status_baru')) ? trim($request->input('status_baru')) : null,
                'catatan' => $this->trimNullable($request->input('catatan')),
                'metadata' => $request->has('metadata') ? $request->input('metadata') : null,
                'alasan_penolakan' => $this->trimNullable($request->input('alasan_penolakan')),
            ];

            $validated = validator($normalized, [
                'id_laporan' => ['required', 'integer', 'exists:laporan,id_laporan'],
                'status_baru' => ['required', 'string', Rule::in(self::STATUS_TERSEDIA)],
                'catatan' => ['nullable', 'string', 'max:2000'],
                'metadata' => ['nullable', 'array'],
                'alasan_penolakan' => ['nullable', 'string', 'max:2000'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            /** @var Laporan $laporan */
            $laporan = Laporan::query()->with('kategori:id_kategori,id_instansi')->findOrFail($validated['id_laporan']);

            if (! $this->dapatMengaksesLaporan($actor, $laporan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengubah status laporan di luar instansi Anda.');
            }

            $statusLama = (string) $laporan->status;
            $statusBaru = (string) $validated['status_baru'];

            if ($statusLama === $statusBaru) {
                return response()->json([
                    'success' => false,
                    'message' => 'Status baru tidak boleh sama dengan status laporan saat ini.',
                ], 422);
            }

            $sumberPerubahan = $actor->isAdmin() ? 'admin' : 'petugas';

            $log = DB::transaction(function () use ($laporan, $actor, $sumberPerubahan, $statusLama, $statusBaru, $validated) {
                $record = StatusLog::create([
                    'id_laporan' => $laporan->id_laporan,
                    'id_pengubah' => (int) $actor->id_user,
                    'sumber_perubahan' => $sumberPerubahan,
                    'status_lama' => $statusLama,
                    'status_baru' => $statusBaru,
                    'catatan' => $validated['catatan'],
                    'metadata' => $validated['metadata'],
                    'created_at' => now(),
                ]);

                $updateLaporan = ['status' => $statusBaru];

                if (in_array($statusBaru, ['diverifikasi', 'diproses', 'selesai'], true) && $laporan->verified_at === null) {
                    $updateLaporan['verified_at'] = now();
                }

                if ($statusBaru === 'selesai') {
                    $updateLaporan['completed_at'] = $laporan->completed_at ?? now();
                    $updateLaporan['alasan_penolakan'] = null;
                } elseif ($statusBaru === 'ditolak') {
                    $updateLaporan['completed_at'] = null;
                    $updateLaporan['alasan_penolakan'] = $validated['alasan_penolakan'] ?? $validated['catatan'];
                } elseif (in_array($statusBaru, ['menunggu', 'diverifikasi', 'diproses'], true)) {
                    $updateLaporan['completed_at'] = null;
                    $updateLaporan['alasan_penolakan'] = null;
                }

                $laporan->update($updateLaporan);

                return $record;
            });

            $log->load([
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'laporan.kategori:id_kategori,id_instansi,nama_kategori',
                'pengubah:id_user,nama_lengkap,email,role,id_instansi',
            ])->loadCount('lampiran');

            return response()->json([
                'success' => true,
                'message' => 'Perubahan status laporan berhasil dicatat.',
                'data' => $this->formatLog($log, includeCounts: true),
            ], 201);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data laporan rujukan tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menyimpan riwayat status laporan ke basis data.');
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian riwayat status.');
            }

            $log = $this->cariLogAtauGagal($id);
            $log->load('laporan.kategori:id_kategori,id_instansi');

            if (! $log->laporan || ! $this->dapatMengaksesLaporan($actor, $log->laporan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses riwayat status di luar instansi Anda.');
            }

            $log->load([
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'pengubah:id_user,nama_lengkap,email,role,id_instansi',
            ])->loadCount('lampiran');

            return response()->json([
                'success' => true,
                'message' => 'Rincian riwayat status laporan berhasil dimuat.',
                'data' => $this->formatLog($log, includeCounts: true),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data riwayat status laporan tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang memperbarui catatan riwayat status.');
            }

            $log = $this->cariLogAtauGagal($id);
            $log->load('laporan.kategori:id_kategori,id_instansi');

            if (! $log->laporan || ! $this->dapatMengaksesLaporan($actor, $log->laporan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk memperbarui riwayat status di luar instansi Anda.');
            }

            if ($actor->isPetugas() && ! $actor->isAdmin() && (int) $log->id_pengubah !== (int) $actor->id_user) {
                return $this->forbiddenResponse('Petugas hanya diperkenankan memperbarui catatan pada riwayat status yang dicatatnya sendiri.');
            }

            $payload = [];
            $rules = [];

            if ($request->has('catatan')) {
                $payload['catatan'] = $this->trimNullable($request->input('catatan'));
                $rules['catatan'] = ['required', 'string', 'min:3', 'max:2000'];
            }

            if ($request->has('metadata')) {
                $payload['metadata'] = $request->input('metadata');
                $rules['metadata'] = ['nullable', 'array'];
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui (catatan atau metadata).',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            DB::transaction(function () use ($log, $validated) {
                $log->update($validated);
            });

            $log->load([
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'pengubah:id_user,nama_lengkap,email,role,id_instansi',
            ])->loadCount('lampiran');

            return response()->json([
                'success' => true,
                'message' => 'Data riwayat status laporan berhasil diperbarui.',
                'data' => $this->formatLog($log, includeCounts: true),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data riwayat status laporan tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal memperbarui catatan riwayat status laporan.');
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

    private function cariLogAtauGagal(int $id): StatusLog
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(StatusLog::class, [$id]);
        }

        return StatusLog::query()->findOrFail($id);
    }

    private function trimNullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function formatLog(StatusLog $log, bool $includeCounts = false): array
    {
        $data = [
            'id_log' => $log->id_log,
            'id_laporan' => $log->id_laporan,
            'id_pengubah' => $log->id_pengubah,
            'sumber_perubahan' => $log->sumber_perubahan,
            'status_lama' => $log->status_lama,
            'status_baru' => $log->status_baru,
            'catatan' => $log->catatan,
            'metadata' => $log->metadata,
            'created_at' => optional($log->created_at)->toIso8601String(),
            'laporan' => $log->relationLoaded('laporan') && $log->laporan
                ? [
                    'id_laporan' => $log->laporan->id_laporan,
                    'client_uuid' => $log->laporan->client_uuid,
                    'kode_laporan' => $log->laporan->kode_laporan,
                    'judul' => $log->laporan->judul,
                    'status' => $log->laporan->status,
                    'prioritas' => $log->laporan->prioritas,
                ]
                : null,
            'pengubah' => $log->relationLoaded('pengubah') && $log->pengubah
                ? [
                    'id_user' => $log->pengubah->id_user,
                    'nama_lengkap' => $log->pengubah->nama_lengkap,
                    'email' => $log->pengubah->email,
                    'role' => $log->pengubah->role,
                ]
                : null,
        ];

        if ($includeCounts) {
            $data['lampiran_count'] = (int) ($log->lampiran_count ?? 0);
        }

        return $data;
    }

    private function namaAtribut(): array
    {
        return [
            'id_laporan' => 'data laporan',
            'status_baru' => 'status laporan baru',
            'sumber_perubahan' => 'sumber perubahan status',
            'catatan' => 'catatan perubahan status',
            'metadata' => 'data tambahan (metadata)',
            'alasan_penolakan' => 'alasan penolakan laporan',
            'per_page' => 'jumlah data per halaman',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'integer' => 'Kolom :attribute harus berupa bilangan bulat.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'array' => 'Kolom :attribute harus berupa objek atau daftar JSON yang sah.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'exists' => 'Data rujukan pada kolom :attribute tidak ditemukan dalam basis data.',
            'in' => 'Nilai kolom :attribute tidak termasuk dalam daftar pilihan yang sah.',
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