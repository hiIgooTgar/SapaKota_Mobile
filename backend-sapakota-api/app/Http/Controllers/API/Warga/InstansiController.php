<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\Instansi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class InstansiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate(
                [
                    'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                    'search' => ['nullable', 'string', 'max:255'],
                    'status' => ['nullable', Rule::in(['aktif', 'nonaktif'])],
                ],
                $this->pesanValidasi()
            );

            $perPage = (int) ($validated['per_page'] ?? 15);
            $search = trim((string) ($validated['search'] ?? ''));
            $status = $validated['status'] ?? 'aktif';

            $query = Instansi::query()
                ->where('status', $status)
                ->withCount('kategoriLaporan')
                ->orderBy('nama_instansi')
                ->orderBy('id_instansi');

            if ($search !== '') {
                $query->where(function (Builder $q) use ($search) {
                    $q->where('nama_instansi', 'like', "%{$search}%")
                        ->orWhere('kode', 'like', "%{$search}%")
                        ->orWhere('deskripsi', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('alamat', 'like', "%{$search}%");
                });
            }

            $paginator = $query->paginate($perPage);

            $items = collect($paginator->items())
                ->map(fn(Instansi $item) => $this->formatInstansi($item))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar instansi berhasil dimuat.',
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
                throw (new ModelNotFoundException())->setModel(Instansi::class, [$id]);
            }

            $instansi = Instansi::query()
                ->where('status', 'aktif')
                ->with('kategoriLaporan:id_kategori,id_instansi,nama_kategori,deskripsi,ai_label,ikon')
                ->withCount('kategoriLaporan')
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Detail instansi berhasil dimuat.',
                'data' => $this->formatInstansi($instansi, includeKategori: true),
            ], Response::HTTP_OK);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data instansi tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }
    }

    private function formatInstansi(Instansi $instansi, bool $includeKategori = false): array
    {
        $data = [
            'id_instansi' => $instansi->id_instansi,
            'nama_instansi' => $instansi->nama_instansi,
            'kode' => $instansi->kode,
            'deskripsi' => $instansi->deskripsi,
            'kontak' => $instansi->kontak,
            'email' => $instansi->email,
            'alamat' => $instansi->alamat,
            'logo' => $instansi->logo,
            'logo_url' => $instansi->resolveLogoUrl(),
            'status' => $instansi->status,
            'kategori_laporan_count' => (int) ($instansi->kategori_laporan_count ?? 0),
            'created_at' => optional($instansi->created_at)->toIso8601String(),
            'updated_at' => optional($instansi->updated_at)->toIso8601String(),
        ];

        if ($includeKategori) {
            $data['kategori_laporan'] = $instansi->kategoriLaporan;
        }

        return $data;
    }

    private function pesanValidasi(): array
    {
        return [
            'per_page.integer' => 'Parameter jumlah data per halaman harus berupa bilangan bulat.',
            'per_page.min' => 'Parameter jumlah data per halaman minimal bernilai :min.',
            'per_page.max' => 'Parameter jumlah data per halaman maksimal bernilai :max.',

            'search.string' => 'Parameter kata kunci pencarian harus berupa teks.',
            'search.max' => 'Parameter kata kunci pencarian maksimal terdiri atas :max karakter.',

            'status.in' => 'Parameter status instansi harus bernilai aktif atau nonaktif.',
        ];
    }
}
