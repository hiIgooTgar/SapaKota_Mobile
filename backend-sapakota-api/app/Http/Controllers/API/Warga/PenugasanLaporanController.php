<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\PenugasanLaporan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class PenugasanLaporanController extends Controller
{
    private const STATUS_TERSEDIA = [
        'ditugaskan',
        'diterima',
        'ditolak',
        'selesai',
        'dibatalkan',
    ];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'id_laporan' => ['nullable', 'integer', 'min:1'],
                'status_penugasan' => [
                    'nullable',
                    'string',
                    Rule::in(self::STATUS_TERSEDIA),
                ],
            ],
            $this->pesanValidasi()
        );

        $user = $request->user();
        $perPage = (int) ($validated['per_page'] ?? 15);

        $query = PenugasanLaporan::query()
            ->with([
                'laporan:id_laporan,id_user,kode_laporan,judul,status,prioritas',
                'instansi:id_instansi,nama_instansi,kode,kontak',
                'petugas:id_user,nama_lengkap',
            ])
            ->whereHas('laporan', function ($q) use ($user) {
                $q->where('id_user', $user->id_user);
            })
            ->orderByDesc('ditugaskan_at')
            ->orderByDesc('id_penugasan');

        if (! empty($validated['id_laporan'])) {
            $query->where('id_laporan', (int) $validated['id_laporan']);
        }

        if (! empty($validated['status_penugasan'])) {
            $query->where('status_penugasan', $validated['status_penugasan']);
        }

        $items = $query->paginate($perPage);

        $formatted = collect($items->items())
            ->map(fn(PenugasanLaporan $item) => $this->formatPenugasan($item))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar penugasan laporan berhasil dimuat.',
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
        $penugasan = PenugasanLaporan::query()
            ->with([
                'laporan:id_laporan,id_user,kode_laporan,judul,status,prioritas',
                'instansi:id_instansi,nama_instansi,kode,kontak',
                'petugas:id_user,nama_lengkap',
            ])
            ->findOrFail($id);

        $user = $request->user();
        if (! $penugasan->laporan || (int) $penugasan->laporan->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang melihat penugasan atas laporan milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail penugasan laporan berhasil dimuat.',
            'data' => $this->formatPenugasan($penugasan),
        ], Response::HTTP_OK);
    }

    private function formatPenugasan(PenugasanLaporan $penugasan): array
    {
        return [
            'id_penugasan' => $penugasan->id_penugasan,
            'id_laporan' => $penugasan->id_laporan,
            'id_instansi' => $penugasan->id_instansi,
            'id_petugas' => $penugasan->id_petugas,
            'catatan_penugasan' => $penugasan->catatan_penugasan,
            'alasan_penolakan' => $penugasan->alasan_penolakan,
            'status_penugasan' => $penugasan->status_penugasan,
            'laporan' => $penugasan->relationLoaded('laporan') && $penugasan->laporan
                ? [
                    'id_laporan' => $penugasan->laporan->id_laporan,
                    'id_user' => $penugasan->laporan->id_user,
                    'kode_laporan' => $penugasan->laporan->kode_laporan,
                    'judul' => $penugasan->laporan->judul,
                    'status' => $penugasan->laporan->status,
                    'prioritas' => $penugasan->laporan->prioritas,
                ]
                : null,
            'instansi' => $penugasan->relationLoaded('instansi') && $penugasan->instansi
                ? [
                    'id_instansi' => $penugasan->instansi->id_instansi,
                    'nama_instansi' => $penugasan->instansi->nama_instansi,
                    'kode' => $penugasan->instansi->kode,
                    'kontak' => $penugasan->instansi->kontak,
                ]
                : null,
            'petugas' => $penugasan->relationLoaded('petugas') && $penugasan->petugas
                ? [
                    'id_user' => $penugasan->petugas->id_user,
                    'nama_lengkap' => $penugasan->petugas->nama_lengkap,
                ]
                : null,
            'ditugaskan_at' => optional($penugasan->ditugaskan_at)->toIso8601String(),
            'diterima_at' => optional($penugasan->diterima_at)->toIso8601String(),
            'selesai_at' => optional($penugasan->selesai_at)->toIso8601String(),
            'updated_at' => optional($penugasan->updated_at)->toIso8601String(),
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

            'status_penugasan.string' => 'Parameter status penugasan harus berupa teks.',
            'status_penugasan.in' => 'Status penugasan tidak sah. Nilai yang diperkenankan: ditugaskan, diterima, ditolak, selesai, atau dibatalkan.',
        ];
    }
}
