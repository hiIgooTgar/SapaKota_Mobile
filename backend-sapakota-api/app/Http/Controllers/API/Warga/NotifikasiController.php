<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class NotifikasiController extends Controller
{
    private const TIPE_TERSEDIA = [
        'status',
        'penugasan',
        'pengumuman',
        'sistem',
    ];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'tipe' => ['nullable', 'string', Rule::in(self::TIPE_TERSEDIA)],
                'sudah_dibaca' => ['nullable', 'boolean'],
                'id_laporan' => ['nullable', 'integer', 'min:1'],
            ],
            $this->pesanValidasi()
        );

        $user = $request->user();
        $perPage = (int) ($validated['per_page'] ?? 15);

        $query = Notifikasi::query()
            ->with('laporan:id_laporan,kode_laporan,judul,status,prioritas')
            ->where('id_user', $user->id_user)
            ->orderByDesc('created_at')
            ->orderByDesc('id_notifikasi');

        if (! empty($validated['tipe'])) {
            $query->where('tipe', $validated['tipe']);
        }

        if ($request->has('sudah_dibaca') && $validated['sudah_dibaca'] !== null) {
            $query->where('sudah_dibaca', filter_var($validated['sudah_dibaca'], FILTER_VALIDATE_BOOL));
        }

        if (! empty($validated['id_laporan'])) {
            $query->where('id_laporan', (int) $validated['id_laporan']);
        }

        $items = $query->paginate($perPage);
        $unreadCount = Notifikasi::where('id_user', $user->id_user)
            ->where('sudah_dibaca', false)
            ->count();

        $formatted = collect($items->items())
            ->map(fn(Notifikasi $item) => $this->formatNotifikasi($item))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar notifikasi berhasil dimuat.',
            'data' => $formatted,
            'meta' => [
                'current_page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
                'last_page' => $items->lastPage(),
                'unread_count' => $unreadCount,
            ],
        ], Response::HTTP_OK);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $notifikasi = Notifikasi::query()
            ->with('laporan:id_laporan,kode_laporan,judul,status,prioritas')
            ->findOrFail($id);

        $user = $request->user();
        if ((int) $notifikasi->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang melihat notifikasi milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail notifikasi berhasil dimuat.',
            'data' => $this->formatNotifikasi($notifikasi),
        ], Response::HTTP_OK);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $notifikasi = Notifikasi::findOrFail($id);
        $user = $request->user();

        if ((int) $notifikasi->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang memperbarui status baca notifikasi milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate(
            [
                'sudah_dibaca' => ['required', 'boolean'],
            ],
            $this->pesanValidasi()
        );

        $sudahDibaca = (bool) $validated['sudah_dibaca'];

        DB::transaction(function () use ($notifikasi, $sudahDibaca) {
            $notifikasi->sudah_dibaca = $sudahDibaca;
            $notifikasi->dibaca_at = $sudahDibaca
                ? ($notifikasi->dibaca_at ?? now())
                : null;
            $notifikasi->save();
        });

        $notifikasi = $notifikasi->fresh('laporan:id_laporan,kode_laporan,judul,status,prioritas');

        return response()->json([
            'success' => true,
            'message' => 'Status baca notifikasi berhasil diperbarui.',
            'data' => $this->formatNotifikasi($notifikasi),
        ], Response::HTTP_OK);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $now = now();

        $diperbarui = Notifikasi::where('id_user', $user->id_user)
            ->where('sudah_dibaca', false)
            ->update([
                'sudah_dibaca' => true,
                'dibaca_at' => $now,
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Seluruh notifikasi yang belum dibaca berhasil ditandai telah dibaca.',
            'meta' => [
                'jumlah_diperbarui' => $diperbarui,
            ],
        ], Response::HTTP_OK);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $notifikasi = Notifikasi::findOrFail($id);
        $user = $request->user();

        if ((int) $notifikasi->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang menghapus notifikasi milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        DB::transaction(function () use ($notifikasi) {
            $notifikasi->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi berhasil dihapus.',
        ], Response::HTTP_OK);
    }

    private function formatNotifikasi(Notifikasi $notifikasi): array
    {
        return [
            'id_notifikasi' => $notifikasi->id_notifikasi,
            'id_user' => $notifikasi->id_user,
            'id_laporan' => $notifikasi->id_laporan,
            'tipe' => $notifikasi->tipe,
            'judul' => $notifikasi->judul,
            'isi' => $notifikasi->isi,
            'data' => $notifikasi->data,
            'sudah_dibaca' => (bool) $notifikasi->sudah_dibaca,
            'dibaca_at' => optional($notifikasi->dibaca_at)->toIso8601String(),
            'created_at' => optional($notifikasi->created_at)->toIso8601String(),
            'laporan' => $notifikasi->relationLoaded('laporan') && $notifikasi->laporan
                ? [
                    'id_laporan' => $notifikasi->laporan->id_laporan,
                    'kode_laporan' => $notifikasi->laporan->kode_laporan,
                    'judul' => $notifikasi->laporan->judul,
                    'status' => $notifikasi->laporan->status,
                    'prioritas' => $notifikasi->laporan->prioritas,
                ]
                : null,
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'per_page.integer' => 'Parameter jumlah data per halaman harus berupa bilangan bulat.',
            'per_page.min' => 'Parameter jumlah data per halaman minimal bernilai :min.',
            'per_page.max' => 'Parameter jumlah data per halaman maksimal bernilai :max.',

            'tipe.string' => 'Parameter tipe notifikasi harus berupa teks.',
            'tipe.in' => 'Tipe notifikasi tidak sah. Nilai yang diperkenankan: status, penugasan, pengumuman, atau sistem.',

            'sudah_dibaca.required' => 'Kolom status telah dibaca wajib diisi.',
            'sudah_dibaca.boolean' => 'Kolom status telah dibaca harus berupa nilai benar atau salah.',

            'id_laporan.integer' => 'Parameter identitas laporan harus berupa bilangan bulat.',
            'id_laporan.min' => 'Parameter identitas laporan minimal bernilai :min.',
        ];
    }
}