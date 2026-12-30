<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\KategoriLaporan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class KategoriLaporanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate(
                [
                    'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                    'id_instansi' => ['nullable', 'integer', 'min:1'],
                    'ai_label' => ['nullable', 'string', 'max:40'],
                    'prioritas_default' => ['nullable', Rule::in(['rendah', 'sedang', 'tinggi', 'darurat'])],
                    'status' => ['nullable', Rule::in(['aktif', 'nonaktif'])],
                    'search' => ['nullable', 'string', 'max:255'],
                ],
                $this->pesanValidasi()
            );

            $perPage = (int) ($validated['per_page'] ?? 15);
            $search = trim((string) ($validated['search'] ?? ''));
            $status = $validated['status'] ?? 'aktif';

            $query = KategoriLaporan::query()
                ->where('status', $status)
                ->with('instansi:id_instansi,nama_instansi,kode,kontak,email,logo,status')
                ->withCount('laporan')
                ->orderBy('nama_kategori')
                ->orderBy('id_kategori');

            if (! empty($validated['id_instansi'])) {
                $query->where('id_instansi', (int) $validated['id_instansi']);
            }

            if (! empty($validated['ai_label'])) {
                $label = Str::of(trim((string) $validated['ai_label']))
                    ->lower()
                    ->replace([' ', '-'], '_')
                    ->toString();
                $query->where('ai_label', $label);
            }

            if (! empty($validated['prioritas_default'])) {
                $query->where('prioritas_default', $validated['prioritas_default']);
            }

            if ($search !== '') {
                $query->where(function (Builder $q) use ($search) {
                    $q->where('nama_kategori', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('ai_label', 'like', "%{$search}%")
                        ->orWhere('deskripsi', 'like', "%{$search}%");
                });
            }

            $paginator = $query->paginate($perPage);

            $items = collect($paginator->items())
                ->map(fn(KategoriLaporan $item) => $this->formatKategori($item))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar kategori laporan berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter permintaan tidak valid.',
                'errors' => $e->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            if ($id <= 0) {
                throw (new ModelNotFoundException())->setModel(KategoriLaporan::class, [$id]);
            }

            $kategori = KategoriLaporan::query()
                ->where('status', 'aktif')
                ->with('instansi:id_instansi,nama_instansi,kode,kontak,email,alamat,logo,status')
                ->withCount('laporan')
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Detail kategori laporan berhasil dimuat.',
                'data' => $this->formatKategori($kategori, includeAlamatInstansi: true),
            ], Response::HTTP_OK);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data kategori laporan tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }
    }

    private function formatKategori(KategoriLaporan $kategori, bool $includeAlamatInstansi = false): array
    {
        $instansiData = null;
        if ($kategori->relationLoaded('instansi') && $kategori->instansi) {
            $instansi = $kategori->instansi;
            $instansiData = [
                'id_instansi' => $instansi->id_instansi,
                'nama_instansi' => $instansi->nama_instansi,
                'kode' => $instansi->kode,
                'kontak' => $instansi->kontak,
                'email' => $instansi->email,
                'logo' => $instansi->logo,
                'logo_url' => method_exists($instansi, 'resolveLogoUrl') ? $instansi->resolveLogoUrl() : null,
                'status' => $instansi->status,
            ];

            if ($includeAlamatInstansi) {
                $instansiData['alamat'] = $instansi->alamat;
            }
        }

        return [
            'id_kategori' => $kategori->id_kategori,
            'id_instansi' => $kategori->id_instansi,
            'nama_kategori' => $kategori->nama_kategori,
            'slug' => $kategori->slug,
            'deskripsi' => $kategori->deskripsi,
            'ai_label' => $kategori->ai_label,
            'ikon' => $kategori->ikon,
            'prioritas_default' => $kategori->prioritas_default,
            'status' => $kategori->status,
            'laporan_count' => (int) ($kategori->laporan_count ?? 0),
            'created_at' => optional($kategori->created_at)->toIso8601String(),
            'updated_at' => optional($kategori->updated_at)->toIso8601String(),
            'instansi' => $instansiData,
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'per_page.integer' => 'Parameter jumlah data per halaman harus berupa bilangan bulat.',
            'per_page.min' => 'Parameter jumlah data per halaman minimal bernilai :min.',
            'per_page.max' => 'Parameter jumlah data per halaman maksimal bernilai :max.',

            'id_instansi.integer' => 'Parameter identitas instansi harus berupa bilangan bulat.',
            'id_instansi.min' => 'Parameter identitas instansi minimal bernilai :min.',

            'ai_label.string' => 'Parameter label AI harus berupa teks.',
            'ai_label.max' => 'Parameter label AI maksimal terdiri atas :max karakter.',

            'prioritas_default.in' => 'Parameter prioritas bawaan harus bernilai rendah, sedang, tinggi, atau darurat.',
            'status.in' => 'Parameter status kategori laporan harus bernilai aktif atau nonaktif.',

            'search.string' => 'Parameter kata kunci pencarian harus berupa teks.',
            'search.max' => 'Parameter kata kunci pencarian maksimal terdiri atas :max karakter.',
        ];
    }
}