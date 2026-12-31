<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Laporan;
use App\Models\PenugasanLaporan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar penugasan laporan.');
            }

            $validated = validator($request->all(), [
                'id_laporan' => ['nullable', 'integer', 'exists:laporan,id_laporan'],
                'id_instansi' => ['nullable', 'integer', 'exists:instansi,id_instansi'],
                'id_petugas' => ['nullable', 'integer', 'exists:users,id_user'],
                'status_penugasan' => ['nullable', 'string', Rule::in(self::STATUS_TERSEDIA)],
                'search' => ['nullable', 'string', 'max:150'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = PenugasanLaporan::query()
                ->with([
                    'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                    'laporan.kategori:id_kategori,id_instansi,nama_kategori',
                    'instansi:id_instansi,nama_instansi,kode',
                    'petugas:id_user,id_instansi,nama_lengkap,email,role',
                    'admin:id_user,nama_lengkap,email,role',
                ])
                ->orderByDesc('id_penugasan');

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                $query->where('id_petugas', $actor->id_user);
            } else {
                if (! empty($validated['id_instansi'])) {
                    $query->where('id_instansi', (int) $validated['id_instansi']);
                }
                if (! empty($validated['id_petugas'])) {
                    $query->where('id_petugas', (int) $validated['id_petugas']);
                }
            }

            if (! empty($validated['id_laporan'])) {
                $query->where('id_laporan', (int) $validated['id_laporan']);
            }

            if (! empty($validated['status_penugasan'])) {
                $query->where('status_penugasan', $validated['status_penugasan']);
            }

            if (! empty($validated['search'])) {
                $search = trim((string) $validated['search']);
                $query->where(function (Builder $q) use ($search) {
                    $q->where('catatan_penugasan', 'like', '%' . $search . '%')
                        ->orWhere('alasan_penolakan', 'like', '%' . $search . '%')
                        ->orWhereHas('laporan', function (Builder $lq) use ($search) {
                            $lq->where('kode_laporan', 'like', '%' . $search . '%')
                                ->orWhere('judul', 'like', '%' . $search . '%');
                        });
                });
            }

            $penugasan = $query->paginate($perPage);

            $items = collect($penugasan->items())
                ->map(fn(PenugasanLaporan $item) => $this->formatPenugasan($item))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar penugasan laporan berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $penugasan->currentPage(),
                    'per_page' => $penugasan->perPage(),
                    'total' => $penugasan->total(),
                    'last_page' => $penugasan->lastPage(),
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
                return $this->forbiddenResponse('Hanya administrator yang berwenang membuat penugasan laporan.');
            }

            $normalized = [
                'id_laporan' => $request->filled('id_laporan') ? (int) $request->input('id_laporan') : null,
                'id_instansi' => $request->filled('id_instansi') ? (int) $request->input('id_instansi') : null,
                'id_petugas' => $request->filled('id_petugas') ? (int) $request->input('id_petugas') : null,
                'catatan_penugasan' => $this->trimNullable($request->input('catatan_penugasan')),
            ];

            $validated = validator($normalized, [
                'id_laporan' => ['required', 'integer', 'exists:laporan,id_laporan'],
                'id_instansi' => ['nullable', 'integer', 'exists:instansi,id_instansi'],
                'id_petugas' => ['required', 'integer', 'exists:users,id_user'],
                'catatan_penugasan' => ['nullable', 'string', 'max:2000'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            /** @var Laporan $laporan */
            $laporan = Laporan::query()->with('kategori:id_kategori,id_instansi')->findOrFail($validated['id_laporan']);

            /** @var User $petugas */
            $petugas = User::query()->findOrFail($validated['id_petugas']);
            if (! $petugas->isPetugas()) {
                throw ValidationException::withMessages([
                    'id_petugas' => ['Pengguna yang dipilih bukan merupakan petugas.'],
                ]);
            }

            $idInstansi = $validated['id_instansi']
                ?? $petugas->id_instansi
                ?? optional($laporan->kategori)->id_instansi;

            if (empty($idInstansi)) {
                throw ValidationException::withMessages([
                    'id_instansi' => ['Instansi penanggung jawab wajib ditentukan.'],
                ]);
            }

            if (! empty($petugas->id_instansi) && (int) $petugas->id_instansi !== (int) $idInstansi) {
                throw ValidationException::withMessages([
                    'id_petugas' => ['Petugas yang dipilih tidak terdaftar pada instansi tersebut.'],
                ]);
            }

            $now = now();
            $penugasan = DB::transaction(function () use ($validated, $idInstansi, $actor, $now) {
                return PenugasanLaporan::create([
                    'id_laporan' => $validated['id_laporan'],
                    'id_instansi' => (int) $idInstansi,
                    'id_petugas' => $validated['id_petugas'],
                    'id_admin' => $actor->id_user,
                    'catatan_penugasan' => $validated['catatan_penugasan'],
                    'alasan_penolakan' => null,
                    'status_penugasan' => 'ditugaskan',
                    'ditugaskan_at' => $now,
                    'diterima_at' => null,
                    'selesai_at' => null,
                    'updated_at' => $now,
                ]);
            });

            $penugasan->load([
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'instansi:id_instansi,nama_instansi,kode',
                'petugas:id_user,id_instansi,nama_lengkap,email,role',
                'admin:id_user,nama_lengkap,email,role',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Penugasan laporan berhasil dibuat.',
                'data' => $this->formatPenugasan($penugasan),
            ], 201);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data rujukan laporan atau petugas tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menyimpan data penugasan laporan ke basis data.');
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian penugasan laporan.');
            }

            $penugasan = $this->cariPenugasanAtauGagal($id);

            if (! $this->dapatMengaksesPenugasan($actor, $penugasan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses penugasan ini.');
            }

            $penugasan->load([
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'laporan.kategori:id_kategori,id_instansi,nama_kategori',
                'instansi:id_instansi,nama_instansi,kode',
                'petugas:id_user,id_instansi,nama_lengkap,email,role',
                'admin:id_user,nama_lengkap,email,role',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Rincian penugasan laporan berhasil dimuat.',
                'data' => $this->formatPenugasan($penugasan),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data penugasan laporan tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang memperbarui penugasan laporan.');
            }

            $penugasan = $this->cariPenugasanAtauGagal($id);

            if (! $this->dapatMengaksesPenugasan($actor, $penugasan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk memperbarui penugasan ini.');
            }

            $payload = [];
            $rules = [];

            if ($request->has('status_penugasan')) {
                $payload['status_penugasan'] = $this->trimNullable($request->input('status_penugasan'));
                $rules['status_penugasan'] = ['required', 'string', Rule::in(self::STATUS_TERSEDIA)];
            }
            if ($request->has('alasan_penolakan')) {
                $payload['alasan_penolakan'] = $this->trimNullable($request->input('alasan_penolakan'));
                $rules['alasan_penolakan'] = ['nullable', 'string', 'max:2000'];
            }
            if ($request->has('catatan_penugasan') && $actor->isAdmin()) {
                $payload['catatan_penugasan'] = $this->trimNullable($request->input('catatan_penugasan'));
                $rules['catatan_penugasan'] = ['nullable', 'string', 'max:2000'];
            }
            if ($request->has('id_instansi') && $actor->isAdmin()) {
                $payload['id_instansi'] = $request->filled('id_instansi') ? (int) $request->input('id_instansi') : null;
                $rules['id_instansi'] = ['required', 'integer', 'exists:instansi,id_instansi'];
            }
            if ($request->has('id_petugas') && $actor->isAdmin()) {
                $payload['id_petugas'] = $request->filled('id_petugas') ? (int) $request->input('id_petugas') : null;
                $rules['id_petugas'] = ['required', 'integer', 'exists:users,id_user'];
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui sesuai kewenangan peran Anda.',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            if (isset($validated['id_petugas'])) {
                $petugas = User::query()->findOrFail($validated['id_petugas']);
                if (! $petugas->isPetugas()) {
                    throw ValidationException::withMessages([
                        'id_petugas' => ['Pengguna yang dipilih bukan merupakan petugas.'],
                    ]);
                }

                $targetInstansi = $validated['id_instansi'] ?? $penugasan->id_instansi;
                if (! empty($petugas->id_instansi) && (int) $petugas->id_instansi !== (int) $targetInstansi) {
                    throw ValidationException::withMessages([
                        'id_petugas' => ['Petugas yang dipilih tidak terdaftar pada instansi tersebut.'],
                    ]);
                }
            }

            $now = now();
            $validated['updated_at'] = $now;

            if (isset($validated['status_penugasan'])) {
                $statusBaru = $validated['status_penugasan'];

                if ($statusBaru === 'diterima') {
                    $validated['diterima_at'] = $penugasan->diterima_at ?? $now;
                    $validated['selesai_at'] = null;
                    $validated['alasan_penolakan'] = null;
                } elseif ($statusBaru === 'selesai') {
                    $validated['diterima_at'] = $penugasan->diterima_at ?? $now;
                    $validated['selesai_at'] = $penugasan->selesai_at ?? $now;
                    $validated['alasan_penolakan'] = null;
                } elseif ($statusBaru === 'ditolak') {
                    $validated['selesai_at'] = null;
                } elseif ($statusBaru === 'ditugaskan') {
                    $validated['diterima_at'] = null;
                    $validated['selesai_at'] = null;
                    $validated['alasan_penolakan'] = null;
                } elseif ($statusBaru === 'dibatalkan') {
                    $validated['selesai_at'] = null;
                }
            }

            DB::transaction(function () use ($penugasan, $validated) {
                $penugasan->update($validated);
            });

            $penugasan->load([
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'instansi:id_instansi,nama_instansi,kode',
                'petugas:id_user,id_instansi,nama_lengkap,email,role',
                'admin:id_user,nama_lengkap,email,role',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Data penugasan laporan berhasil diperbarui.',
                'data' => $this->formatPenugasan($penugasan),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data penugasan laporan tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal memperbarui data penugasan laporan pada basis data.');
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus data penugasan laporan.');
            }

            $penugasan = $this->cariPenugasanAtauGagal($id);

            DB::transaction(function () use ($penugasan) {
                $penugasan->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Data penugasan laporan berhasil dihapus.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data penugasan laporan tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus data penugasan laporan dari basis data.');
        }
    }

    private function isAdminOrPetugas(?User $actor): bool
    {
        return $actor !== null && ($actor->isAdmin() || $actor->isPetugas());
    }

    private function dapatMengaksesPenugasan(User $actor, PenugasanLaporan $penugasan): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }

        if ($actor->isPetugas()) {
            return (int) $penugasan->id_petugas === (int) $actor->id_user;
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

    private function cariPenugasanAtauGagal(int $id): PenugasanLaporan
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(PenugasanLaporan::class, [$id]);
        }

        return PenugasanLaporan::query()->findOrFail($id);
    }

    private function trimNullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function formatPenugasan(PenugasanLaporan $penugasan): array
    {
        return [
            'id_penugasan' => $penugasan->id_penugasan,
            'id_laporan' => $penugasan->id_laporan,
            'id_instansi' => $penugasan->id_instansi,
            'id_petugas' => $penugasan->id_petugas,
            'id_admin' => $penugasan->id_admin,
            'catatan_penugasan' => $penugasan->catatan_penugasan,
            'alasan_penolakan' => $penugasan->alasan_penolakan,
            'status_penugasan' => $penugasan->status_penugasan,
            'laporan' => $penugasan->relationLoaded('laporan') && $penugasan->laporan
                ? [
                    'id_laporan' => $penugasan->laporan->id_laporan,
                    'client_uuid' => $penugasan->laporan->client_uuid,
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
                ]
                : null,
            'petugas' => $penugasan->relationLoaded('petugas') && $penugasan->petugas
                ? [
                    'id_user' => $penugasan->petugas->id_user,
                    'id_instansi' => $penugasan->petugas->id_instansi,
                    'nama_lengkap' => $penugasan->petugas->nama_lengkap,
                    'email' => $penugasan->petugas->email,
                    'role' => $penugasan->petugas->role,
                ]
                : null,
            'admin' => $penugasan->relationLoaded('admin') && $penugasan->admin
                ? [
                    'id_user' => $penugasan->admin->id_user,
                    'nama_lengkap' => $penugasan->admin->nama_lengkap,
                    'email' => $penugasan->admin->email,
                    'role' => $penugasan->admin->role,
                ]
                : null,
            'ditugaskan_at' => optional($penugasan->ditugaskan_at)->toIso8601String(),
            'diterima_at' => optional($penugasan->diterima_at)->toIso8601String(),
            'selesai_at' => optional($penugasan->selesai_at)->toIso8601String(),
            'updated_at' => optional($penugasan->updated_at)->toIso8601String(),
        ];
    }

    private function namaAtribut(): array
    {
        return [
            'id_laporan' => 'data laporan',
            'id_instansi' => 'instansi penanggung jawab',
            'id_petugas' => 'petugas lapangan',
            'catatan_penugasan' => 'catatan penugasan',
            'alasan_penolakan' => 'alasan penolakan penugasan',
            'status_penugasan' => 'status penugasan',
            'search' => 'kata kunci pencarian',
            'per_page' => 'jumlah data per halaman',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'integer' => 'Kolom :attribute harus berupa bilangan bulat.',
            'string' => 'Kolom :attribute harus berupa teks.',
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
