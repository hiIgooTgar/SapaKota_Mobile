<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\KategoriLaporan;
use App\Models\Laporan;
use App\Models\StatusLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LaporanController extends Controller
{
    private const STATUS_TERSEDIA = [
        'menunggu',
        'diverifikasi',
        'diproses',
        'selesai',
        'ditolak',
    ];

    private const PRIORITAS_TERSEDIA = [
        'rendah',
        'sedang',
        'tinggi',
        'darurat',
    ];

    public function index(Request $request): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang mengakses daftar laporan.');
            }

            $validated = validator($request->all(), [
                'status' => ['nullable', 'string', Rule::in(self::STATUS_TERSEDIA)],
                'prioritas' => ['nullable', 'string', Rule::in(self::PRIORITAS_TERSEDIA)],
                'id_kategori' => ['nullable', 'integer', 'exists:kategori_laporan,id_kategori'],
                'id_instansi' => ['nullable', 'integer', 'exists:instansi,id_instansi'],
                'ai_dikoreksi' => ['nullable', 'boolean'],
                'search' => ['nullable', 'string', 'max:150'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $perPage = (int) ($validated['per_page'] ?? 15);

            $query = Laporan::query()
                ->with([
                    'pelapor:id_user,nama_lengkap,email,role,kecamatan,kelurahan,alamat',
                    'kategori:id_kategori,id_instansi,nama_kategori,slug,ai_label,ikon,prioritas_default',
                    'kategori.instansi:id_instansi,nama_instansi,kode',
                ])
                ->withCount(['lampiran', 'dukungan', 'penugasan'])
                ->orderByDesc('id_laporan');

            if ($actor->isPetugas() && ! $actor->isAdmin()) {
                if (empty($actor->id_instansi)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $idInstansi = (int) $actor->id_instansi;
                    $query->whereHas('kategori', function (Builder $q) use ($idInstansi) {
                        $q->where('id_instansi', $idInstansi);
                    });
                }
            } elseif (! empty($validated['id_instansi'])) {
                $idInstansi = (int) $validated['id_instansi'];
                $query->whereHas('kategori', function (Builder $q) use ($idInstansi) {
                    $q->where('id_instansi', $idInstansi);
                });
            }

            if (! empty($validated['status'])) {
                $query->where('status', $validated['status']);
            }

            if (! empty($validated['prioritas'])) {
                $query->where('prioritas', $validated['prioritas']);
            }

            if (! empty($validated['id_kategori'])) {
                $query->where('id_kategori', (int) $validated['id_kategori']);
            }

            if (array_key_exists('ai_dikoreksi', $validated) && $validated['ai_dikoreksi'] !== null) {
                $query->where('ai_dikoreksi', (bool) $validated['ai_dikoreksi']);
            }

            if (! empty($validated['search'])) {
                $search = trim((string) $validated['search']);
                $query->where(function (Builder $q) use ($search) {
                    $q->where('kode_laporan', 'like', '%' . $search . '%')
                        ->orWhere('judul', 'like', '%' . $search . '%')
                        ->orWhere('deskripsi', 'like', '%' . $search . '%')
                        ->orWhere('alamat_teks', 'like', '%' . $search . '%')
                        ->orWhere('client_uuid', 'like', '%' . $search . '%');
                });
            }

            $reports = $query->paginate($perPage);

            $items = collect($reports->items())
                ->map(fn(Laporan $laporan) => $this->formatLaporan($laporan, includeCounts: true))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar laporan berhasil dimuat.',
                'data' => $items,
                'meta' => [
                    'current_page' => $reports->currentPage(),
                    'per_page' => $reports->perPage(),
                    'total' => $reports->total(),
                    'last_page' => $reports->lastPage(),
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
                return $this->forbiddenResponse('Hanya administrator yang berwenang mencatat laporan secara manual.');
            }

            $normalized = [
                'client_uuid' => $this->trimNullable($request->input('client_uuid')) ?? (string) Str::uuid(),
                'kode_laporan' => $this->trimNullable($request->input('kode_laporan')),
                'id_user' => $request->filled('id_user') ? (int) $request->input('id_user') : null,
                'id_kategori' => $request->filled('id_kategori') ? (int) $request->input('id_kategori') : null,
                'id_laporan_induk' => $request->filled('id_laporan_induk') ? (int) $request->input('id_laporan_induk') : null,
                'judul' => $this->trimNullable($request->input('judul')),
                'deskripsi' => $this->trimNullable($request->input('deskripsi')),
                'latitude' => $request->input('latitude'),
                'longitude' => $request->input('longitude'),
                'alamat_teks' => $this->trimNullable($request->input('alamat_teks')),
                'prioritas' => $this->trimNullable($request->input('prioritas')),
                'ai_label' => $this->normalisasiLabel($request->input('ai_label')),
                'ai_confidence' => $request->filled('ai_confidence') ? $request->input('ai_confidence') : null,
            ];

            $validated = validator($normalized, [
                'client_uuid' => ['required', 'uuid', Rule::unique('laporan', 'client_uuid')],
                'kode_laporan' => ['nullable', 'string', 'max:50', Rule::unique('laporan', 'kode_laporan')],
                'id_user' => ['required', 'integer', 'exists:users,id_user'],
                'id_kategori' => ['required', 'integer', Rule::exists('kategori_laporan', 'id_kategori')->where('status', 'aktif')],
                'id_laporan_induk' => ['nullable', 'integer', 'exists:laporan,id_laporan'],
                'judul' => ['required', 'string', 'min:5', 'max:150'],
                'deskripsi' => ['required', 'string', 'min:10', 'max:5000'],
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                'alamat_teks' => ['nullable', 'string', 'max:255'],
                'prioritas' => ['nullable', 'string', Rule::in(self::PRIORITAS_TERSEDIA)],
                'ai_label' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
                'ai_confidence' => ['nullable', 'numeric', 'between:0,1'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $kategori = KategoriLaporan::query()->find($validated['id_kategori']);
            $prioritas = $validated['prioritas'] ?? $kategori?->prioritas_default ?? 'sedang';

            $laporan = DB::transaction(function () use ($validated, $actor, $prioritas) {
                $laporan = Laporan::create([
                    'client_uuid' => $validated['client_uuid'],
                    'id_user' => $validated['id_user'],
                    'id_kategori' => $validated['id_kategori'],
                    'id_laporan_induk' => $validated['id_laporan_induk'],
                    'judul' => $validated['judul'],
                    'deskripsi' => $validated['deskripsi'],
                    'latitude' => $validated['latitude'],
                    'longitude' => $validated['longitude'],
                    'alamat_teks' => $validated['alamat_teks'],
                    'status' => 'menunggu',
                    'prioritas' => $prioritas,
                    'ai_label' => $validated['ai_label'],
                    'ai_confidence' => $validated['ai_confidence'],
                    'ai_dikoreksi' => false,
                    'ai_label_koreksi' => null,
                    'alasan_penolakan' => null,
                ]);

                $laporan->update([
                    'kode_laporan' => $validated['kode_laporan'] ?? $this->buatKodeLaporan($laporan),
                ]);

                $this->catatStatus($laporan, $actor, null, 'menunggu', 'Laporan dicatat secara manual oleh administrator.');

                return $laporan;
            });

            $laporan->load([
                'pelapor:id_user,nama_lengkap,email,role,kecamatan,kelurahan,alamat',
                'kategori:id_kategori,id_instansi,nama_kategori,slug,ai_label,ikon,prioritas_default',
                'kategori.instansi:id_instansi,nama_instansi,kode',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Data laporan berhasil disimpan.',
                'data' => $this->formatLaporan($laporan),
            ], 201);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menyimpan data laporan ke basis data.');
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang melihat rincian laporan.');
            }

            $laporan = $this->cariLaporanAtauGagal($id);

            if (! $this->dapatMengaksesLaporan($actor, $laporan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk mengakses laporan di luar instansi Anda.');
            }

            $laporan->load([
                'pelapor:id_user,nama_lengkap,email,role,kecamatan,kelurahan,alamat',
                'kategori:id_kategori,id_instansi,nama_kategori,slug,ai_label,ikon,prioritas_default',
                'kategori.instansi:id_instansi,nama_instansi,kode',
                'laporanInduk:id_laporan,kode_laporan,judul,status',
            ])->loadCount(['lampiran', 'dukungan', 'penugasan']);

            return response()->json([
                'success' => true,
                'message' => 'Rincian laporan berhasil dimuat.',
                'data' => $this->formatLaporan($laporan, includeCounts: true),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data laporan tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $this->isAdminOrPetugas($actor)) {
                return $this->forbiddenResponse('Hanya administrator dan petugas yang berwenang memperbarui laporan.');
            }

            $laporan = $this->cariLaporanAtauGagal($id);

            if (! $this->dapatMengaksesLaporan($actor, $laporan)) {
                return $this->forbiddenResponse('Anda tidak memiliki kewenangan untuk memperbarui laporan di luar instansi Anda.');
            }

            $payload = [];

            if ($request->has('status')) {
                $payload['status'] = $this->trimNullable($request->input('status'));
            }
            if ($request->has('prioritas')) {
                $payload['prioritas'] = $this->trimNullable($request->input('prioritas'));
            }
            if ($request->has('alasan_penolakan')) {
                $payload['alasan_penolakan'] = $this->trimNullable($request->input('alasan_penolakan'));
            }
            if ($request->has('kode_laporan') && $actor->isAdmin()) {
                $payload['kode_laporan'] = $this->trimNullable($request->input('kode_laporan'));
            }
            if ($request->has('id_kategori') && $actor->isAdmin()) {
                $payload['id_kategori'] = $request->filled('id_kategori') ? (int) $request->input('id_kategori') : null;
            }
            if ($request->has('id_laporan_induk') && $actor->isAdmin()) {
                $payload['id_laporan_induk'] = $request->filled('id_laporan_induk') ? (int) $request->input('id_laporan_induk') : null;
            }
            if ($request->has('judul') && $actor->isAdmin()) {
                $payload['judul'] = $this->trimNullable($request->input('judul'));
            }
            if ($request->has('deskripsi') && $actor->isAdmin()) {
                $payload['deskripsi'] = $this->trimNullable($request->input('deskripsi'));
            }
            if ($request->has('latitude') && $actor->isAdmin()) {
                $payload['latitude'] = $request->input('latitude');
            }
            if ($request->has('longitude') && $actor->isAdmin()) {
                $payload['longitude'] = $request->input('longitude');
            }
            if ($request->has('alamat_teks') && $actor->isAdmin()) {
                $payload['alamat_teks'] = $this->trimNullable($request->input('alamat_teks'));
            }
            if ($request->has('ai_dikoreksi')) {
                $payload['ai_dikoreksi'] = filter_var($request->input('ai_dikoreksi'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            }
            if ($request->has('ai_label_koreksi')) {
                $payload['ai_label_koreksi'] = $this->normalisasiLabel($request->input('ai_label_koreksi'));
            }

            $rules = [];
            if (array_key_exists('status', $payload)) {
                $rules['status'] = ['required', 'string', Rule::in(self::STATUS_TERSEDIA)];
            }
            if (array_key_exists('prioritas', $payload)) {
                $rules['prioritas'] = ['required', 'string', Rule::in(self::PRIORITAS_TERSEDIA)];
            }
            if (array_key_exists('alasan_penolakan', $payload)) {
                $rules['alasan_penolakan'] = ['nullable', 'string', 'max:2000'];
            }
            if (array_key_exists('kode_laporan', $payload)) {
                $rules['kode_laporan'] = [
                    'nullable',
                    'string',
                    'max:50',
                    Rule::unique('laporan', 'kode_laporan')->ignore($laporan->id_laporan, 'id_laporan'),
                ];
            }
            if (array_key_exists('id_kategori', $payload)) {
                $rules['id_kategori'] = ['required', 'integer', 'exists:kategori_laporan,id_kategori'];
            }
            if (array_key_exists('id_laporan_induk', $payload)) {
                $rules['id_laporan_induk'] = ['nullable', 'integer', 'exists:laporan,id_laporan', Rule::notIn([$laporan->id_laporan])];
            }
            if (array_key_exists('judul', $payload)) {
                $rules['judul'] = ['required', 'string', 'min:5', 'max:150'];
            }
            if (array_key_exists('deskripsi', $payload)) {
                $rules['deskripsi'] = ['required', 'string', 'min:10', 'max:5000'];
            }
            if (array_key_exists('latitude', $payload)) {
                $rules['latitude'] = ['required', 'numeric', 'between:-90,90'];
            }
            if (array_key_exists('longitude', $payload)) {
                $rules['longitude'] = ['required', 'numeric', 'between:-180,180'];
            }
            if (array_key_exists('alamat_teks', $payload)) {
                $rules['alamat_teks'] = ['nullable', 'string', 'max:255'];
            }
            if (array_key_exists('ai_dikoreksi', $payload)) {
                $rules['ai_dikoreksi'] = ['required', 'boolean'];
            }
            if (array_key_exists('ai_label_koreksi', $payload)) {
                $rules['ai_label_koreksi'] = ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'];
            }

            if (empty($rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak terdapat ruas data yang sah untuk diperbarui sesuai kewenangan peran Anda.',
                ], 422);
            }

            $validated = validator($payload, $rules, $this->pesanValidasi(), $this->namaAtribut())->validate();

            if (! empty($validated['ai_label_koreksi']) && ! array_key_exists('ai_dikoreksi', $validated)) {
                $validated['ai_dikoreksi'] = true;
            }

            if (isset($validated['status'])) {
                if (in_array($validated['status'], ['diverifikasi', 'diproses', 'selesai'], true) && $laporan->verified_at === null) {
                    $validated['verified_at'] = now();
                }

                if ($validated['status'] === 'selesai') {
                    $validated['completed_at'] = $laporan->completed_at ?? now();
                    $validated['alasan_penolakan'] = null;
                } elseif ($validated['status'] === 'ditolak') {
                    $validated['completed_at'] = null;
                } elseif (in_array($validated['status'], ['menunggu', 'diverifikasi', 'diproses'], true)) {
                    $validated['completed_at'] = null;
                    $validated['alasan_penolakan'] = null;
                }
            }

            $statusLama = $laporan->status;

            DB::transaction(function () use ($laporan, $actor, $validated, $statusLama) {
                $laporan->update($validated);

                if ($laporan->status !== $statusLama) {
                    $this->catatStatus($laporan, $actor, $statusLama, $laporan->status, $laporan->alasan_penolakan);
                }
            });

            $laporan->load([
                'pelapor:id_user,nama_lengkap,email,role,kecamatan,kelurahan,alamat',
                'kategori:id_kategori,id_instansi,nama_kategori,slug,ai_label,ikon,prioritas_default',
                'kategori.instansi:id_instansi,nama_instansi,kode',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Data laporan berhasil diperbarui.',
                'data' => $this->formatLaporan($laporan),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data laporan tidak ditemukan.',
            ], 404);
        } catch (ValidationException $e) {
            return $this->responValidasiGagal($e);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal memperbarui data laporan pada basis data.');
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $actor = $request->user();
            if (! $actor || ! $actor->isAdmin()) {
                return $this->forbiddenResponse('Hanya administrator yang berwenang menghapus data laporan.');
            }

            $laporan = $this->cariLaporanAtauGagal($id);

            DB::transaction(function () use ($laporan) {
                $laporan->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Data laporan berhasil dihapus secara lunak.',
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data laporan tidak ditemukan.',
            ], 404);
        } catch (QueryException $e) {
            return $this->tanganiQueryException($e, 'Gagal menghapus data laporan pada basis data.');
        }
    }

    private function buatKodeLaporan(Laporan $laporan): string
    {
        return sprintf('SPK-%s-%04d', $laporan->created_at->format('Ymd'), $laporan->id_laporan);
    }

    private function catatStatus(Laporan $laporan, User $actor, ?string $statusLama, string $statusBaru, ?string $catatan): void
    {
        StatusLog::create([
            'id_laporan' => $laporan->id_laporan,
            'id_pengubah' => $actor->id_user,
            'sumber_perubahan' => $actor->isAdmin() ? 'admin' : 'petugas',
            'status_lama' => $statusLama,
            'status_baru' => $statusBaru,
            'catatan' => $catatan,
            'created_at' => now(),
        ]);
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

    private function cariLaporanAtauGagal(int $id): Laporan
    {
        if ($id <= 0) {
            throw (new ModelNotFoundException())->setModel(Laporan::class, [$id]);
        }

        return Laporan::query()->findOrFail($id);
    }

    private function trimNullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function normalisasiLabel(mixed $value): ?string
    {
        $trimmed = $this->trimNullable($value);
        if ($trimmed === null) {
            return null;
        }

        return Str::of($trimmed)->lower()->replace([' ', '-'], '_')->toString();
    }

    private function formatLaporan(Laporan $laporan, bool $includeCounts = false): array
    {
        $data = [
            'id_laporan' => $laporan->id_laporan,
            'client_uuid' => $laporan->client_uuid,
            'kode_laporan' => $laporan->kode_laporan,
            'id_user' => $laporan->id_user,
            'id_kategori' => $laporan->id_kategori,
            'id_laporan_induk' => $laporan->id_laporan_induk,
            'judul' => $laporan->judul,
            'deskripsi' => $laporan->deskripsi,
            'latitude' => (float) $laporan->latitude,
            'longitude' => (float) $laporan->longitude,
            'alamat_teks' => $laporan->alamat_teks,
            'status' => $laporan->status,
            'prioritas' => $laporan->prioritas,
            'ai_label' => $laporan->ai_label,
            'ai_confidence' => $laporan->ai_confidence !== null ? (float) $laporan->ai_confidence : null,
            'ai_dikoreksi' => (bool) $laporan->ai_dikoreksi,
            'ai_label_koreksi' => $laporan->ai_label_koreksi,
            'alasan_penolakan' => $laporan->alasan_penolakan,
            'pelapor' => $laporan->relationLoaded('pelapor') && $laporan->pelapor
                ? [
                    'id_user' => $laporan->pelapor->id_user,
                    'nama_lengkap' => $laporan->pelapor->nama_lengkap,
                    'email' => $laporan->pelapor->email,
                    'role' => $laporan->pelapor->role,
                    'kecamatan' => $laporan->pelapor->kecamatan,
                    'kelurahan' => $laporan->pelapor->kelurahan,
                    'alamat' => $laporan->pelapor->alamat,
                ]
                : null,
            'kategori' => $laporan->relationLoaded('kategori') && $laporan->kategori
                ? [
                    'id_kategori' => $laporan->kategori->id_kategori,
                    'id_instansi' => $laporan->kategori->id_instansi,
                    'nama_kategori' => $laporan->kategori->nama_kategori,
                    'slug' => $laporan->kategori->slug,
                    'ai_label' => $laporan->kategori->ai_label,
                    'ikon' => $laporan->kategori->ikon,
                    'prioritas_default' => $laporan->kategori->prioritas_default,
                    'instansi' => $laporan->kategori->relationLoaded('instansi') && $laporan->kategori->instansi
                        ? [
                            'id_instansi' => $laporan->kategori->instansi->id_instansi,
                            'nama_instansi' => $laporan->kategori->instansi->nama_instansi,
                            'kode' => $laporan->kategori->instansi->kode,
                        ]
                        : null,
                ]
                : null,
            'laporan_induk' => $laporan->relationLoaded('laporanInduk') && $laporan->laporanInduk
                ? [
                    'id_laporan' => $laporan->laporanInduk->id_laporan,
                    'kode_laporan' => $laporan->laporanInduk->kode_laporan,
                    'judul' => $laporan->laporanInduk->judul,
                    'status' => $laporan->laporanInduk->status,
                ]
                : null,
            'verified_at' => optional($laporan->verified_at)->toIso8601String(),
            'completed_at' => optional($laporan->completed_at)->toIso8601String(),
            'created_at' => optional($laporan->created_at)->toIso8601String(),
            'updated_at' => optional($laporan->updated_at)->toIso8601String(),
        ];

        if ($includeCounts) {
            $data['lampiran_count'] = (int) ($laporan->lampiran_count ?? 0);
            $data['dukungan_count'] = (int) ($laporan->dukungan_count ?? 0);
            $data['penugasan_count'] = (int) ($laporan->penugasan_count ?? 0);
        }

        return $data;
    }

    private function namaAtribut(): array
    {
        return [
            'client_uuid' => 'identifikasi unik klien',
            'kode_laporan' => 'kode laporan',
            'id_user' => 'pengguna pelapor',
            'id_kategori' => 'kategori laporan',
            'id_laporan_induk' => 'laporan induk',
            'id_instansi' => 'instansi penanggung jawab',
            'judul' => 'judul laporan',
            'deskripsi' => 'uraian laporan',
            'latitude' => 'koordinat lintang',
            'longitude' => 'koordinat bujur',
            'alamat_teks' => 'alamat lokasi',
            'status' => 'status laporan',
            'prioritas' => 'tingkat prioritas laporan',
            'ai_label' => 'label klasifikasi kecerdasan buatan',
            'ai_confidence' => 'tingkat keyakinan kecerdasan buatan',
            'ai_dikoreksi' => 'status koreksi kecerdasan buatan',
            'ai_label_koreksi' => 'label koreksi kecerdasan buatan',
            'alasan_penolakan' => 'alasan penolakan laporan',
            'search' => 'kata kunci pencarian',
            'per_page' => 'jumlah data per halaman',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'integer' => 'Kolom :attribute harus berupa bilangan bulat.',
            'numeric' => 'Kolom :attribute harus berupa angka.',
            'boolean' => 'Kolom :attribute harus bernilai benar atau salah.',
            'uuid' => 'Kolom :attribute harus memenuhi format UUID yang sah.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'min.numeric' => 'Nilai kolom :attribute sekurang-kurangnya :min.',
            'max.numeric' => 'Nilai kolom :attribute paling banyak :max.',
            'between.numeric' => 'Nilai kolom :attribute harus berada di antara :min sampai dengan :max.',
            'exists' => 'Data rujukan pada kolom :attribute tidak ditemukan dalam basis data.',
            'unique' => 'Nilai kolom :attribute telah terdaftar dan tidak diperkenankan ganda.',
            'in' => 'Nilai kolom :attribute tidak termasuk dalam daftar pilihan yang sah.',
            'not_in' => 'Nilai kolom :attribute tidak diperkenankan sama dengan data acuan.',
            'regex' => 'Format penulisan kolom :attribute tidak sesuai ketentuan.',
            'id_laporan_induk.not_in' => 'Laporan induk tidak diperkenankan merujuk kepada laporan itu sendiri.',
            'ai_label.regex' => 'Label klasifikasi kecerdasan buatan hanya diperkenankan memuat huruf kecil, angka, dan garis bawah.',
            'ai_label_koreksi.regex' => 'Label koreksi kecerdasan buatan hanya diperkenankan memuat huruf kecil, angka, dan garis bawah.',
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
                    'message' => 'Terjadi duplikasi data laporan pada basis data.',
                ], 409);
            }

            if ($driverCode === 1451 || $driverCode === 1452) {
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