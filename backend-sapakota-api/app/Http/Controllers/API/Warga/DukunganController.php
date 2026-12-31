<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\Dukungan;
use App\Models\Laporan;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class DukunganController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'id_laporan' => ['nullable', 'integer', 'min:1'],
                'mine' => ['nullable', 'boolean'],
            ],
            $this->pesanValidasi()
        );

        $user = $request->user();
        $perPage = (int) ($validated['per_page'] ?? 15);
        $mineOnly = filter_var($validated['mine'] ?? false, FILTER_VALIDATE_BOOL);

        $query = Dukungan::query()
            ->with([
                'laporan:id_laporan,id_user,kode_laporan,judul,status,prioritas',
                'user:id_user,nama_lengkap,kelurahan,rt_rw',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id_dukungan');

        if (! empty($validated['id_laporan'])) {
            $query->where('id_laporan', (int) $validated['id_laporan']);
        }

        if ($mineOnly && $user) {
            $query->where('id_user', $user->id_user);
        }

        $items = $query->paginate($perPage);

        $formatted = collect($items->items())
            ->map(fn(Dukungan $item) => $this->formatDukungan($item))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar dukungan laporan berhasil dimuat.',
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
        $dukungan = Dukungan::query()
            ->with([
                'laporan:id_laporan,id_user,kode_laporan,judul,status,prioritas',
                'user:id_user,nama_lengkap,kelurahan,rt_rw',
            ])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Detail dukungan laporan berhasil dimuat.',
            'data' => $this->formatDukungan($dukungan),
        ], Response::HTTP_OK);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'id_laporan' => ['required', 'integer', Rule::exists('laporan', 'id_laporan')],
            ],
            $this->pesanValidasi()
        );

        $user = $request->user();
        $idLaporan = (int) $validated['id_laporan'];

        $laporan = Laporan::findOrFail($idLaporan);

        $sudahAda = Dukungan::query()
            ->where('id_laporan', $laporan->id_laporan)
            ->where('id_user', $user->id_user)
            ->exists();

        if ($sudahAda) {
            return response()->json([
                'success' => false,
                'error_code' => 'DUPLICATE_SUPPORT',
                'message' => 'Anda telah memberikan dukungan pada laporan ini sebelumnya.',
            ], Response::HTTP_CONFLICT);
        }

        try {
            $dukungan = DB::transaction(function () use ($laporan, $user) {
                return Dukungan::create([
                    'id_laporan' => $laporan->id_laporan,
                    'id_user' => $user->id_user,
                    'created_at' => now(),
                ]);
            });
        } catch (QueryException $e) {
            $sqlState = $e->errorInfo[0] ?? null;
            $driverCode = $e->errorInfo[1] ?? null;

            if ($sqlState === '23000' && $driverCode === 1062) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'DUPLICATE_SUPPORT',
                    'message' => 'Anda telah memberikan dukungan pada laporan ini sebelumnya.',
                ], Response::HTTP_CONFLICT);
            }

            throw $e;
        }

        $dukungan->load([
            'laporan:id_laporan,id_user,kode_laporan,judul,status,prioritas',
            'user:id_user,nama_lengkap,kelurahan,rt_rw',
        ]);

        $totalDukungan = Dukungan::where('id_laporan', $laporan->id_laporan)->count();

        return response()->json([
            'success' => true,
            'message' => 'Dukungan terhadap laporan berhasil ditambahkan.',
            'data' => $this->formatDukungan($dukungan),
            'meta' => [
                'total_dukungan' => $totalDukungan,
            ],
        ], Response::HTTP_CREATED);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $dukungan = Dukungan::findOrFail($id);
        $user = $request->user();

        if ((int) $dukungan->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang mencabut dukungan milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        $idLaporan = (int) $dukungan->id_laporan;

        DB::transaction(function () use ($dukungan) {
            $dukungan->delete();
        });

        $totalDukungan = Dukungan::where('id_laporan', $idLaporan)->count();

        return response()->json([
            'success' => true,
            'message' => 'Dukungan terhadap laporan berhasil dicabut.',
            'meta' => [
                'total_dukungan' => $totalDukungan,
            ],
        ], Response::HTTP_OK);
    }

    private function formatDukungan(Dukungan $dukungan): array
    {
        return [
            'id_dukungan' => $dukungan->id_dukungan,
            'id_laporan' => $dukungan->id_laporan,
            'id_user' => $dukungan->id_user,
            'created_at' => optional($dukungan->created_at)->toIso8601String(),
            'laporan' => $dukungan->relationLoaded('laporan') && $dukungan->laporan
                ? [
                    'id_laporan' => $dukungan->laporan->id_laporan,
                    'id_user' => $dukungan->laporan->id_user,
                    'kode_laporan' => $dukungan->laporan->kode_laporan,
                    'judul' => $dukungan->laporan->judul,
                    'status' => $dukungan->laporan->status,
                    'prioritas' => $dukungan->laporan->prioritas,
                ]
                : null,
            'user' => $dukungan->relationLoaded('user') && $dukungan->user
                ? [
                    'id_user' => $dukungan->user->id_user,
                    'nama_lengkap' => $dukungan->user->nama_lengkap,
                    'kelurahan' => $dukungan->user->kelurahan,
                    'rt_rw' => $dukungan->user->rt_rw,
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

            'id_laporan.required' => 'Kolom laporan rujukan wajib diisi.',
            'id_laporan.integer' => 'Kolom laporan rujukan harus berupa bilangan bulat.',
            'id_laporan.min' => 'Parameter identitas laporan minimal bernilai :min.',
            'id_laporan.exists' => 'Laporan rujukan tidak ditemukan dalam basis data.',

            'mine.boolean' => 'Parameter penyaringan dukungan milik sendiri harus berupa nilai benar atau salah.',
        ];
    }
}
