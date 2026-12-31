<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\LampiranStatusLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class LampiranStatusLogController extends Controller
{
    private const DEFAULT_DISK = 'public';
    private const JENIS_FILE_TERSEDIA = [
        'foto',
        'video',
        'dokumen',
        'lainnya',
    ];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'id_log' => ['nullable', 'integer', 'min:1'],
                'id_laporan' => ['nullable', 'integer', 'min:1'],
                'jenis_file' => ['nullable', 'string', Rule::in(self::JENIS_FILE_TERSEDIA)],
            ],
            $this->pesanValidasi()
        );

        $user = $request->user();
        $perPage = (int) ($validated['per_page'] ?? 15);

        $query = LampiranStatusLog::query()
            ->with([
                'statusLog:id_log,id_laporan,sumber_perubahan,status_lama,status_baru,catatan,metadata,created_at',
                'statusLog.laporan:id_laporan,id_user,kode_laporan,judul,status,prioritas',
            ])
            ->whereHas('statusLog.laporan', function ($q) use ($user) {
                $q->where('id_user', $user->id_user);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id_lampiran');

        if (! empty($validated['id_log'])) {
            $query->where('id_log', (int) $validated['id_log']);
        }

        if (! empty($validated['id_laporan'])) {
            $idLaporan = (int) $validated['id_laporan'];
            $query->whereHas('statusLog', function ($q) use ($idLaporan) {
                $q->where('id_laporan', $idLaporan);
            });
        }

        if (! empty($validated['jenis_file'])) {
            $query->where('jenis_file', $validated['jenis_file']);
        }

        $items = $query->paginate($perPage);

        $formatted = collect($items->items())
            ->map(fn(LampiranStatusLog $item) => $this->formatLampiran($item))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar lampiran riwayat status laporan berhasil dimuat.',
            'data' => $formatted,
            'meta' => [
                'current_page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
                'last_page' => $items->lastPage(),
            ],
        ], Response::HTTP_OK);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $lampiran = LampiranStatusLog::query()
            ->with([
                'statusLog:id_log,id_laporan,sumber_perubahan,status_lama,status_baru,catatan,metadata,created_at',
                'statusLog.laporan:id_laporan,id_user,kode_laporan,judul,status,prioritas',
            ])
            ->findOrFail($id);

        $user = $request->user();
        $laporan = optional($lampiran->statusLog)->laporan;

        if (! $laporan || (int) $laporan->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang melihat lampiran riwayat status atas laporan milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail lampiran riwayat status laporan berhasil dimuat.',
            'data' => $this->formatLampiran($lampiran),
        ], Response::HTTP_OK);
    }

    private function formatLampiran(LampiranStatusLog $lampiran): array
    {
        $data = [
            'id_lampiran' => $lampiran->id_lampiran,
            'id_log' => $lampiran->id_log,
            'disk' => $lampiran->disk ?: self::DEFAULT_DISK,
            'nama_file' => $lampiran->nama_file,
            'path_file' => $lampiran->path_file,
            'url_file' => $lampiran->resolveFileUrl(),
            'mime_type' => $lampiran->mime_type,
            'jenis_file' => $lampiran->jenis_file,
            'ukuran_file' => (int) $lampiran->ukuran_file,
            'created_at' => optional($lampiran->created_at)->toIso8601String(),
        ];

        if ($lampiran->relationLoaded('statusLog') && $lampiran->statusLog) {
            $log = $lampiran->statusLog;
            $data['status_log'] = [
                'id_log' => $log->id_log,
                'id_laporan' => $log->id_laporan,
                'sumber_perubahan' => $log->sumber_perubahan,
                'status_lama' => $log->status_lama,
                'status_baru' => $log->status_baru,
                'catatan' => $log->catatan,
                'metadata' => $log->metadata,
                'created_at' => optional($log->created_at)->toIso8601String(),
                'laporan' => $log->relationLoaded('laporan') && $log->laporan
                    ? [
                        'id_laporan' => $log->laporan->id_laporan,
                        'id_user' => $log->laporan->id_user,
                        'kode_laporan' => $log->laporan->kode_laporan,
                        'judul' => $log->laporan->judul,
                        'status' => $log->laporan->status,
                        'prioritas' => $log->laporan->prioritas,
                    ]
                    : null,
            ];
        }

        return $data;
    }

    private function pesanValidasi(): array
    {
        return [
            'per_page.integer' => 'Parameter jumlah data per halaman harus berupa bilangan bulat.',
            'per_page.min' => 'Parameter jumlah data per halaman minimal bernilai :min.',
            'per_page.max' => 'Parameter jumlah data per halaman maksimal bernilai :max.',

            'id_log.integer' => 'Parameter identitas riwayat status harus berupa bilangan bulat.',
            'id_log.min' => 'Parameter identitas riwayat status minimal bernilai :min.',

            'id_laporan.integer' => 'Parameter identitas laporan harus berupa bilangan bulat.',
            'id_laporan.min' => 'Parameter identitas laporan minimal bernilai :min.',

            'jenis_file.string' => 'Parameter jenis berkas harus berupa teks.',
            'jenis_file.in' => 'Jenis berkas tidak sah. Nilai yang diperkenankan: foto, video, dokumen, atau lainnya.',
        ];
    }
}