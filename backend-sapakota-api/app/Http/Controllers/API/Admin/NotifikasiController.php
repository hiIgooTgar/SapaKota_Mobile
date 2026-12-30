<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Laporan;
use App\Models\Notifikasi;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar notifikasi.');
            }

            $validated = validator($request->all(), [
                'id_user' => ['nullable', 'integer', 'exists:users,id_user'],
                'id_laporan' => ['nullable', 'integer', 'exists:laporan,id_laporan'],
                'tipe' => ['nullable', 'string', Rule::in(self::TIPE_TERSEDIA)],
                'sudah_dibaca' => ['nullable', 'boolean'],
                'search' => ['nullable', 'string', 'max:120'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = Notifikasi::query()
                ->with([
                    'user:id_user,nama_lengkap,email,role,id_instansi',
                    'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                    'laporan.kategori:id_kategori,id_instansi,nama_kategori',
                ])
                ->orderByDesc('created_at')
                ->orderByDesc('id_notifikasi');

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                $idInstansi = $actor->id_instansi ? (int) $actor->id_instansi : null;
                $query->where(function (Builder $q) use ($actor, $idInstansi) {
                    $q->where('id_user', (int) $actor->id_user);

                    if ($idInstansi !== null) {
                        $q->orWhereHas('laporan.kategori', function (Builder $sub) use ($idInstansi) {
                            $sub->where('id_instansi', $idInstansi);
                        });
                    }
                });
            }

            if (! empty($validated['id_user'])) {
                $idUser = (int) $validated['id_user'];
                if ($actor->isPetugas() && ! $actor->isAdmin() && $idUser !== (int) $actor->id_user) {
                    return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses notifikasi milik pengguna lain.');
                }
                $query->where('id_user', $idUser);
            }

            if (! empty($validated['id_laporan'])) {
                $idLaporan = (int) $validated['id_laporan'];
                if ($actor->isPetugas() && ! $actor->isAdmin()) {
                    $laporan = Laporan::query()->with('kategori:id_kategori,id_instansi')->find($idLaporan);
                    if ($laporan && ! $this->dapatMengaksesLaporan($actor, $laporan)) {
                        return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses notifikasi laporan di luar instansi Anda.');
                    }
                }
                $query->where('id_laporan', $idLaporan);
            }

            if (! empty($validated['tipe'])) {
                $query->where('tipe', $validated['tipe']);
            }

            if (array_key_exists('sudah_dibaca', $validated) && $validated['sudah_dibaca'] !== null) {
                $query->where('sudah_dibaca', (bool) $validated['sudah_dibaca']);
            }

            if (! empty($validated['search'])) {
                $search = trim((string) $validated['search']);
                $query->where(function (Builder $q) use ($search) {
                    $q->where('judul', 'like', '%' . $search . '%')
                        ->orWhere('isi', 'like', '%' . $search . '%');
                });
            }

            $items = $query->paginate($perPage);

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
                return $this->forbiddenResponse('Hanya administrator yang berwenang menerbitkan notifikasi secara langsung.');
            }

            $normalized = [
                'id_user' => $request->filled('id_user') ? (int) $request->input('id_user') : null,
                'id_laporan' => $request->filled('id_laporan') ? (int) $request->input('id_laporan') : null,
                'tipe' => $request->filled('tipe') ? $this->trimNullable($request->input('tipe')) : 'sistem',
                'judul' => $this->trimNullable($request->input('judul')),
                'isi' => $this->trimNullable($request->input('isi')),
                'data' => $request->has('data') ? $request->input('data') : null,
                'sudah_dibaca' => $request->has('sudah_dibaca')
                    ? filter_var($request->input('sudah_dibaca'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                    : false,
            ];

            $validated = validator($normalized, [
                'id_user' => ['required', 'integer', 'exists:users,id_user'],
                'id_laporan' => ['nullable', 'integer', 'exists:laporan,id_laporan'],
                'tipe' => ['required', 'string', Rule::in(self::TIPE_TERSEDIA)],
                'judul' => ['required', 'string', 'min:3', 'max:120'],
                'isi' => ['required', 'string', 'min:5', 'max:5000'],
                'data' => ['nullable', 'array'],
                'sudah_dibaca' => ['required', 'boolean'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $sudahDibaca = (bool) $validated['sudah_dibaca'];
            $now = now();

            $notifikasi = DB::transaction(function () use ($validated, $sudahDibaca, $now) {
                return Notifikasi::create([
                    'id_user' => (int) $validated['id_user'],
                    'id_laporan' => $validated['id_laporan'] !== null ? (int) $validated['id_laporan'] : null,
                    'tipe' => $validated['tipe'],
                    'judul' => $validated['judul'],
                    'isi' => $validated['isi'],
                    'data' => $validated['data'],
                    'sudah_dibaca' => $sudahDibaca,
                    'dibaca_at' => $sudahDibaca ? $now : null,
                    'created_at' => $now,
                ]);
            });

            $notifikasi->load([
                'user:id_user,nama_lengkap,email,role,id_instansi',
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'laporan.kategori:id_kategori,id_instansi,nama_kategori',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Data notifikasi berhasil disimpan.',
                'data' => $this->formatNotifikasi($notifikasi),
            ], 201);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menyimpan data notifikasi ke basis data.');
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian notifikasi.');
            }

            $notifikasi = $this->cariNotifikasiAtauGagal($id);
            $notifikasi->load('laporan.kategori:id_kategori,id_instansi');

            if (! $this->dapatMengaksesNotifikasi($actor, $notifikasi)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses notifikasi tersebut.');
            }

            $notifikasi->load([
                'user:id_user,nama_lengkap,email,role,id_instansi',
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'laporan.kategori:id_kategori,id_instansi,nama_kategori',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Rincian notifikasi berhasil dimuat.',
                'data' => $this->formatNotifikasi($notifikasi),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data notifikasi tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang memperbarui notifikasi.');
            }

            $notifikasi = $this->cariNotifikasiAtauGagal($id);
            $notifikasi->load('laporan.kategori:id_kategori,id_instansi');

            if (! $this->dapatMengaksesNotifikasi($actor, $notifikasi)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk memperbarui notifikasi tersebut.');
            }

            $payload = [];
            $rules = [];

            if ($request->has('sudah_dibaca')) {
                $payload['sudah_dibaca'] = filter_var($request->input('sudah_dibaca'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $rules['sudah_dibaca'] = ['required', 'boolean'];
            }

            if ($actor->isAdmin()) {
                if ($request->has('tipe')) {
                    $payload['tipe'] = $this->trimNullable($request->input('tipe'));
                    $rules['tipe'] = ['required', 'string', Rule::in(self::TIPE_TERSEDIA)];
                }
                if ($request->has('judul')) {
                    $payload['judul'] = $this->trimNullable($request->input('judul'));
                    $rules['judul'] = ['required', 'string', 'min:3', 'max:120'];
                }
                if ($request->has('isi')) {
                    $payload['isi'] = $this->trimNullable($request->input('isi'));
                    $rules['isi'] = ['required', 'string', 'min:5', 'max:5000'];
                }
                if ($request->has('data')) {
                    $payload['data'] = $request->input('data');
                    $rules['data'] = ['nullable', 'array'];
                }
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui sesuai kewenangan peran Anda.',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            if (array_key_exists('sudah_dibaca', $validated)) {
                $validated['dibaca_at'] = $validated['sudah_dibaca']
                    ? ($notifikasi->dibaca_at ?? now())
                    : null;
            }

            DB::transaction(function () use ($notifikasi, $validated) {
                $notifikasi->update($validated);
            });

            $notifikasi->load([
                'user:id_user,nama_lengkap,email,role,id_instansi',
                'laporan:id_laporan,client_uuid,kode_laporan,judul,status,prioritas,id_kategori',
                'laporan.kategori:id_kategori,id_instansi,nama_kategori',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Data notifikasi berhasil diperbarui.',
                'data' => $this->formatNotifikasi($notifikasi),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data notifikasi tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal memperbarui data notifikasi pada basis data.');
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus data notifikasi.');
            }

            $notifikasi = $this->cariNotifikasiAtauGagal($id);

            DB::transaction(function () use ($notifikasi) {
                $notifikasi->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Data notifikasi berhasil dihapus.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data notifikasi tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus data notifikasi dari basis data.');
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

    private function dapatMengaksesNotifikasi(User $actor, Notifikasi $notifikasi): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }

        if ($actor->isPetugas()) {
            if ((int) $notifikasi->id_user === (int) $actor->id_user) {
                return true;
            }

            if ($notifikasi->laporan) {
                return $this->dapatMengaksesLaporan($actor, $notifikasi->laporan);
            }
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

    private function cariNotifikasiAtauGagal(int $id): Notifikasi
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(Notifikasi::class, [$id]);
        }

        return Notifikasi::query()->findOrFail($id);
    }

    private function trimNullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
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
            'user' => $notifikasi->relationLoaded('user') && $notifikasi->user
                ? [
                    'id_user' => $notifikasi->user->id_user,
                    'nama_lengkap' => $notifikasi->user->nama_lengkap,
                    'email' => $notifikasi->user->email,
                    'role' => $notifikasi->user->role,
                ]
                : null,
            'laporan' => $notifikasi->relationLoaded('laporan') && $notifikasi->laporan
                ? [
                    'id_laporan' => $notifikasi->laporan->id_laporan,
                    'client_uuid' => $notifikasi->laporan->client_uuid,
                    'kode_laporan' => $notifikasi->laporan->kode_laporan,
                    'judul' => $notifikasi->laporan->judul,
                    'status' => $notifikasi->laporan->status,
                    'prioritas' => $notifikasi->laporan->prioritas,
                ]
                : null,
        ];
    }

    private function namaAtribut(): array
    {
        return [
            'id_user' => 'pengguna penerima',
            'id_laporan' => 'data laporan',
            'tipe' => 'tipe notifikasi',
            'judul' => 'judul notifikasi',
            'isi' => 'isi notifikasi',
            'data' => 'data tambahan notifikasi',
            'sudah_dibaca' => 'status keterbacaan notifikasi',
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
            'array' => 'Kolom :attribute harus berupa objek atau daftar JSON yang sah.',
            'boolean' => 'Kolom :attribute harus bernilai benar atau salah.',
            'in' => 'Nilai kolom :attribute harus bernilai status, penugasan, pengumuman, atau sistem.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'exists' => 'Data rujukan pada kolom :attribute tidak ditemukan dalam basis data.',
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