<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\StatusLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class StatusLogController extends Controller
{
    private const STATUS_TERSEDIA = [
        'menunggu',
        'diverifikasi',
        'diproses',
        'selesai',
        'ditolak',
    ];

    private const SUMBER_PERUBAHAN_TERSEDIA = [
        'admin',
        'petugas',
        'system',
    ];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'id_laporan' => ['nullable', 'integer', 'min:1'],
                'status_baru' => [
                    'nullable',
                    'string',
                    Rule::in(self::STATUS_TERSEDIA),
                ],
                'sumber_perubahan' => [
                    'nullable',
                    'string',
                    Rule::in(self::SUMBER_PERUBAHAN_TERSEDIA),
                ],
            ],
            $this->pesanValidasi()
        );

        $user = $request->user();
        $perPage = (int) ($validated['per_page'] ?? 15);

        $query = StatusLog::query()
            ->with([
                'laporan:id_laporan,id_user,kode_laporan,judul,status,prioritas',
                'pengubah:id_user,nama_lengkap,role',
                'lampiran',
            ])
            ->withCount('lampiran')
            ->whereHas('laporan', function ($q) use ($user) {
                $q->where('id_user', $user->id_user);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id_log');

        if (! empty($validated['id_laporan'])) {
            $query->where('id_laporan', (int) $validated['id_laporan']);
        }

        if (! empty($validated['status_baru'])) {
            $query->where('status_baru', $validated['status_baru']);
        }

        if (! empty($validated['sumber_perubahan'])) {
            $query->where('sumber_perubahan', $validated['sumber_perubahan']);
        }

        $items = $query->paginate($perPage);

        $formatted = collect($items->items())
            ->map(fn(StatusLog $log) => $this->formatLog($log))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar riwayat perubahan status laporan berhasil dimuat.',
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
        $log = StatusLog::query()
            ->with([
                'laporan:id_laporan,id_user,kode_laporan,judul,status,prioritas',
                'pengubah:id_user,nama_lengkap,role',
                'lampiran',
            ])
            ->withCount('lampiran')
            ->findOrFail($id);

        $user = $request->user();
        if (! $log->laporan || (int) $log->laporan->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang melihat riwayat status atas laporan milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail riwayat perubahan status laporan berhasil dimuat.',
            'data' => $this->formatLog($log),
        ], Response::HTTP_OK);
    }

    private function formatLog(StatusLog $log): array
    {
        return [
            'id_log' => $log->id_log,
            'id_laporan' => $log->id_laporan,
            'id_pengubah' => $log->id_pengubah,
            'sumber_perubahan' => $log->sumber_perubahan,
            'status_lama' => $log->status_lama,
            'status_baru' => $log->status_baru,
            'catatan' => $log->catatan,
            'metadata' => $log->metadata,
            'created_at' => optional($log->created_at)->toIso8601String(),
            'lampiran_count' => (int) ($log->lampiran_count ?? 0),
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
            'pengubah' => $log->relationLoaded('pengubah') && $log->pengubah
                ? [
                    'id_user' => $log->pengubah->id_user,
                    'nama_lengkap' => $log->pengubah->nama_lengkap,
                    'role' => $log->pengubah->role,
                ]
                : null,
            'lampiran' => $log->relationLoaded('lampiran')
                ? $log->lampiran
                : [],
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'per_page.integer' => 'Parameter jumlah data per halaman harus berupa bilangan bulat.',
            'per_page.min' => 'Parameter jumlah data per halaman minimal bernilai :min.',
            'per_page.max' => 'Parameter jumlah data per halaman maksimal bernilai :max.',

            'id_laporan.integer' => 'Parameter identitas laporan harus berupa bilangan bulat.',
            'id_laporan.min' => 'Parameter identitas laporan minimal bernilai :min.',

            'status_baru.string' => 'Parameter status baru harus berupa teks.',
            'status_baru.in' => 'Status baru tidak sah. Nilai yang diperkenankan: menunggu, diverifikasi, diproses, selesai, atau ditolak.',

            'sumber_perubahan.string' => 'Parameter sumber perubahan harus berupa teks.',
            'sumber_perubahan.in' => 'Sumber perubahan tidak sah. Nilai yang diperkenankan: admin, petugas, atau system.',
        ];
    }
}