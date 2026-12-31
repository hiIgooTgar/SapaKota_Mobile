<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dukungan;
use App\Models\Laporan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DukunganController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar dukungan laporan.');
            }

            $validated = validator($request->all(), [
                'id_laporan' => ['nullable', 'integer', 'exists:laporan,id_laporan'],
                'id_user' => ['nullable', 'integer', 'exists:users,id_user'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = Dukungan::query()
                ->with([
                    'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                    'laporan.kategori:id_kategori,id_instansi,nama_kategori',
                    'user:id_user,nama_lengkap,email,role,kelurahan,rt_rw',
                ])
                ->orderByDesc('created_at')
                ->orderByDesc('id_dukungan');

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
                    return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses dukungan laporan di luar instansi Anda.');
                }
                $query->where('id_laporan', $idLaporan);
            }

            if (! empty($validated['id_user'])) {
                $query->where('id_user', (int) $validated['id_user']);
            }

            $dukungan = $query->paginate($perPage);

            $items = collect($dukungan->items())
                ->map(fn(Dukungan $item) => $this->formatDukungan($item))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar dukungan laporan berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $dukungan->currentPage(),
                    'per_page' => $dukungan->perPage(),
                    'total' => $dukungan->total(),
                    'last_page' => $dukungan->lastPage(),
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
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang mencatat data dukungan laporan secara administratif.');
            }

            $normalized = [
                'id_laporan' => $request->filled('id_laporan') ? (int) $request->input('id_laporan') : null,
                'id_user' => $request->filled('id_user') ? (int) $request->input('id_user') : null,
            ];

            $validated = validator($normalized, [
                'id_laporan' => ['required', 'integer', 'exists:laporan,id_laporan'],
                'id_user' => [
                    'required',
                    'integer',
                    'exists:users,id_user',
                    Rule::unique('dukungan', 'id_user')->where(function ($query) use ($normalized) {
                        return $query->where('id_laporan', $normalized['id_laporan']);
                    }),
                ],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $dukungan = DB::transaction(function () use ($validated) {
                return Dukungan::create([
                    'id_laporan' => (int) $validated['id_laporan'],
                    'id_user' => (int) $validated['id_user'],
                    'created_at' => now(),
                ]);
            });

            $dukungan->load([
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'laporan.kategori:id_kategori,id_instansi,nama_kategori',
                'user:id_user,nama_lengkap,email,role,kelurahan,rt_rw',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Data dukungan laporan berhasil dicatat.',
                'data' => $this->formatDukungan($dukungan),
            ], 201);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menyimpan data dukungan laporan ke basis data.');
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian dukungan laporan.');
            }

            $dukungan = $this->cariDukunganAtauGagal($id);
            $dukungan->load('laporan.kategori:id_kategori,id_instansi');

            if (! $dukungan->laporan || ! $this->dapatMengaksesLaporan($actor, $dukungan->laporan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses dukungan laporan di luar instansi Anda.');
            }

            $dukungan->load([
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'user:id_user,nama_lengkap,email,role,kelurahan,rt_rw',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Rincian dukungan laporan berhasil dimuat.',
                'data' => $this->formatDukungan($dukungan),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data dukungan laporan tidak ditemukan.',
            ], 404);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus data dukungan laporan.');
            }

            $dukungan = $this->cariDukunganAtauGagal($id);

            DB::transaction(function () use ($dukungan) {
                $dukungan->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Data dukungan laporan berhasil dihapus.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data dukungan laporan tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus data dukungan laporan dari basis data.');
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

    private function cariDukunganAtauGagal(int $id): Dukungan
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(Dukungan::class, [$id]);
        }

        return Dukungan::query()->findOrFail($id);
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
                    'client_uuid' => $dukungan->laporan->client_uuid,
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
                    'email' => $dukungan->user->email,
                    'role' => $dukungan->user->role,
                    'kelurahan' => $dukungan->user->kelurahan,
                    'rt_rw' => $dukungan->user->rt_rw,
                ]
                : null,
        ];
    }

    private function namaAtribut(): array
    {
        return [
            'id_laporan' => 'data laporan',
            'id_user' => 'pengguna pendukung',
            'per_page' => 'jumlah data per halaman',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'integer' => 'Kolom :attribute harus berupa bilangan bulat.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'exists' => 'Data rujukan pada kolom :attribute tidak ditemukan dalam basis data.',
            'unique' => 'Pengguna yang bersangkutan telah memberikan dukungan pada laporan tersebut.',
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

        if ($sqlState === '23000') {
            if ($driverCode === 1062) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dukungan pengguna pada laporan tersebut sudah tercatat dan tidak diperkenankan ganda.',
                ], 409);
            }

            if (in_array($driverCode, [1451, 1452], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Operasi tidak dapat diproses karena terdapat keterkaitan relasi pada basis data.',
                ], 409);
            }
        }

        return response()->json([
            'success' => false,
            'message' => $fallbackMessage,
        ], 500);
    }
}
