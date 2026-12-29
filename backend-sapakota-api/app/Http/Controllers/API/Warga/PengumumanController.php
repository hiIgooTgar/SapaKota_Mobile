<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\Pengumuman;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PengumumanController extends Controller
{
    private const DISK = 'public';

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'search' => ['nullable', 'string', 'max:255'],
            ],
            $this->pesanValidasi()
        );

        $perPage = (int) ($validated['per_page'] ?? 15);
        $search = trim((string) ($validated['search'] ?? ''));
        $today = now()->toDateString();

        $query = Pengumuman::query()
            ->with('penulis:id_user,nama_lengkap,role')
            ->where('status_publikasi', 'publish')
            ->where(function ($q) use ($today) {
                $q->whereNull('tgl_terbit')
                    ->orWhereDate('tgl_terbit', '<=', $today);
            })
            ->orderByDesc('tgl_terbit')
            ->orderByDesc('id_pengumuman');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('ringkasan', 'like', "%{$search}%")
                    ->orWhere('isi', 'like', "%{$search}%");
            });
        }

        $items = $query->paginate($perPage);

        $formatted = collect($items->items())
            ->map(fn(Pengumuman $item) => $this->formatPengumuman($item))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengumuman berhasil dimuat.',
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
        $today = now()->toDateString();

        $pengumuman = Pengumuman::query()
            ->with('penulis:id_user,nama_lengkap,role')
            ->where('status_publikasi', 'publish')
            ->where(function ($q) use ($today) {
                $q->whereNull('tgl_terbit')
                    ->orWhereDate('tgl_terbit', '<=', $today);
            })
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Detail pengumuman berhasil dimuat.',
            'data' => $this->formatPengumuman($pengumuman),
        ], Response::HTTP_OK);
    }

    private function formatPengumuman(Pengumuman $pengumuman): array
    {
        $urlGambar = null;
        if (! empty($pengumuman->gambar)) {
            $trimmed = trim((string) $pengumuman->gambar);
            if (Str::startsWith($trimmed, ['http://', 'https://'])) {
                $urlGambar = $trimmed;
            } else {
                /** @var FilesystemAdapter $disk */
                $disk = Storage::disk(self::DISK);
                $urlGambar = $disk->url($trimmed);
            }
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
                    'role' => $pengumuman->penulis->role,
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

            'search.string' => 'Parameter kata kunci pencarian harus berupa teks.',
            'search.max' => 'Parameter kata kunci pencarian maksimal terdiri atas :max karakter.',
        ];
    }
}