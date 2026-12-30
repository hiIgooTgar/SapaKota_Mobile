<?php

namespace App\Http\Controllers\API\Warga;

use App\Http\Controllers\Controller;
use App\Models\KategoriLaporan;
use App\Models\Laporan;
use App\Models\StatusLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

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
        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $mineOnly = filter_var($request->query('mine', false), FILTER_VALIDATE_BOOL);
        $status = trim((string) $request->query('status', ''));
        $prioritas = trim((string) $request->query('prioritas', ''));
        $idKategori = $request->query('id_kategori');
        $search = trim((string) $request->query('search', ''));
        $user = $request->user();

        $query = Laporan::query()
            ->with([
                'pelapor:id_user,nama_lengkap,kecamatan,kelurahan',
                'kategori:id_kategori,id_instansi,nama_kategori,slug,ai_label,ikon,prioritas_default',
                'kategori.instansi:id_instansi,nama_instansi,kode',
            ])
            ->withCount(['dukungan', 'lampiran'])
            ->latest('id_laporan');

        if ($mineOnly && $user) {
            $query->where('id_user', $user->id_user);
        }

        if ($status !== '' && in_array($status, self::STATUS_TERSEDIA, true)) {
            $query->where('status', $status);
        }

        if ($prioritas !== '' && in_array($prioritas, self::PRIORITAS_TERSEDIA, true)) {
            $query->where('prioritas', $prioritas);
        }

        if ($idKategori !== null && $idKategori !== '') {
            $query->where('id_kategori', (int) $idKategori);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('kode_laporan', 'like', "%{$search}%")
                    ->orWhere('judul', 'like', "%{$search}%")
                    ->orWhere('alamat_teks', 'like', "%{$search}%");
            });
        }

        $items = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar laporan warga berhasil dimuat.',
            'data' => $items->items(),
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
        $laporan = Laporan::query()
            ->with([
                'pelapor:id_user,nama_lengkap,kecamatan,kelurahan',
                'kategori:id_kategori,id_instansi,nama_kategori,slug,ai_label,ikon,prioritas_default',
                'kategori.instansi:id_instansi,nama_instansi,kode,kontak',
                'laporanInduk:id_laporan,kode_laporan,judul,status',
                'lampiran',
                'statusLogs',
            ])
            ->withCount(['dukungan', 'lampiran'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Detail laporan berhasil dimuat.',
            'data' => $laporan,
        ], Response::HTTP_OK);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'client_uuid' => ['required', 'uuid', Rule::unique('laporan', 'client_uuid')],
                'id_kategori' => ['required', 'integer', Rule::exists('kategori_laporan', 'id_kategori')->where('status', 'aktif')],
                'id_laporan_induk' => ['nullable', 'integer', Rule::exists('laporan', 'id_laporan')],
                'judul' => ['required', 'string', 'min:5', 'max:255'],
                'deskripsi' => ['required', 'string', 'min:10'],
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                'alamat_teks' => ['nullable', 'string', 'max:255'],
                'ai_label' => ['nullable', 'string', 'max:255'],
                'ai_confidence' => ['nullable', 'numeric', 'between:0,1'],
            ],
            $this->pesanValidasi()
        );

        $user = $request->user();
        $kategori = KategoriLaporan::query()->find($validated['id_kategori']);
        $prioritas = $kategori?->prioritas_default ?? 'sedang';
        $aiLabel = $validated['ai_label'] ?? null;

        $laporan = DB::transaction(function () use ($validated, $user, $prioritas, $aiLabel) {
            $laporan = Laporan::create([
                'client_uuid' => strtolower($validated['client_uuid']),
                'id_user' => $user->id_user,
                'id_kategori' => (int) $validated['id_kategori'],
                'id_laporan_induk' => isset($validated['id_laporan_induk']) ? (int) $validated['id_laporan_induk'] : null,
                'judul' => trim($validated['judul']),
                'deskripsi' => trim($validated['deskripsi']),
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'alamat_teks' => isset($validated['alamat_teks']) ? trim($validated['alamat_teks']) : null,
                'status' => 'menunggu',
                'prioritas' => $prioritas,
                'ai_label' => $aiLabel,
                'ai_confidence' => $validated['ai_confidence'] ?? null,
                'ai_dikoreksi' => false,
                'ai_label_koreksi' => null,
                'alasan_penolakan' => null,
            ]);

            $laporan->update(['kode_laporan' => $this->buatKodeLaporan($laporan)]);

            StatusLog::create([
                'id_laporan' => $laporan->id_laporan,
                'id_pengubah' => null,
                'sumber_perubahan' => 'system',
                'status_lama' => null,
                'status_baru' => 'menunggu',
                'catatan' => 'Laporan baru berhasil diterima oleh sistem SapaKota.',
                'created_at' => now(),
            ]);

            return $laporan;
        });

        $laporan->load([
            'pelapor:id_user,nama_lengkap,kecamatan,kelurahan',
            'kategori:id_kategori,id_instansi,nama_kategori,slug,ai_label,ikon,prioritas_default',
            'kategori.instansi:id_instansi,nama_instansi,kode',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil dikirimkan dan sedang menunggu verifikasi.',
            'data' => $laporan,
        ], Response::HTTP_CREATED);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $laporan = Laporan::findOrFail($id);
        $user = $request->user();

        if ((int) $laporan->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang mengubah laporan milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($laporan->status !== 'menunggu') {
            return response()->json([
                'success' => false,
                'error_code' => 'REPORT_LOCKED',
                'message' => 'Laporan tidak dapat diubah karena telah diverifikasi atau sedang diproses oleh petugas.',
            ], Response::HTTP_CONFLICT);
        }

        $validated = $request->validate(
            [
                'id_kategori' => ['sometimes', 'required', 'integer', Rule::exists('kategori_laporan', 'id_kategori')],
                'judul' => ['sometimes', 'required', 'string', 'min:5', 'max:255'],
                'deskripsi' => ['sometimes', 'required', 'string', 'min:10'],
                'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
                'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
                'alamat_teks' => ['nullable', 'string', 'max:255'],
            ],
            $this->pesanValidasi()
        );

        if (array_key_exists('id_kategori', $validated)) {
            $idKategoriBaru = (int) $validated['id_kategori'];
            if ($idKategoriBaru !== (int) $laporan->id_kategori) {
                $kategoriBaru = KategoriLaporan::query()->find($idKategoriBaru);
                $laporan->id_kategori = $idKategoriBaru;
                $laporan->prioritas = $kategoriBaru?->prioritas_default ?? $laporan->prioritas;
            }
        }
        if (array_key_exists('judul', $validated)) {
            $laporan->judul = trim($validated['judul']);
        }
        if (array_key_exists('deskripsi', $validated)) {
            $laporan->deskripsi = trim($validated['deskripsi']);
        }
        if (array_key_exists('latitude', $validated)) {
            $laporan->latitude = $validated['latitude'];
        }
        if (array_key_exists('longitude', $validated)) {
            $laporan->longitude = $validated['longitude'];
        }
        if (array_key_exists('alamat_teks', $validated)) {
            $laporan->alamat_teks = $validated['alamat_teks'] !== null ? trim($validated['alamat_teks']) : null;
        }

        $laporan->save();

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil diperbarui.',
            'data' => $laporan->fresh([
                'pelapor:id_user,nama_lengkap,kecamatan,kelurahan',
                'kategori:id_kategori,id_instansi,nama_kategori,slug,ai_label,ikon,prioritas_default',
            ]),
        ], Response::HTTP_OK);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $laporan = Laporan::findOrFail($id);
        $user = $request->user();

        if ((int) $laporan->id_user !== (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN_OWNER',
                'message' => 'Akses ditolak. Anda hanya berwenang menghapus laporan milik Anda sendiri.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($laporan->status !== 'menunggu') {
            return response()->json([
                'success' => false,
                'error_code' => 'REPORT_LOCKED',
                'message' => 'Laporan tidak dapat dihapus karena telah diverifikasi atau sedang diproses oleh petugas.',
            ], Response::HTTP_CONFLICT);
        }

        $laporan->delete();

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil dibatalkan dan diarsipkan.',
        ], Response::HTTP_OK);
    }

    private function buatKodeLaporan(Laporan $laporan): string
    {
        return sprintf('SPK-%s-%04d', $laporan->created_at->format('Ymd'), $laporan->id_laporan);
    }

    private function pesanValidasi(): array
    {
        return [
            'client_uuid.required' => 'Kolom identitas unik perangkat wajib diisi.',
            'client_uuid.uuid' => 'Kolom identitas unik perangkat harus memenuhi format UUID yang sah.',
            'client_uuid.unique' => 'Laporan dengan identitas unik tersebut telah tercatat sebelumnya.',

            'id_kategori.required' => 'Kolom kategori laporan wajib diisi.',
            'id_kategori.integer' => 'Kolom kategori laporan harus berupa bilangan bulat.',
            'id_kategori.exists' => 'Kategori laporan yang dipilih tidak terdaftar atau sudah tidak aktif.',

            'id_laporan_induk.integer' => 'Kolom laporan induk harus berupa bilangan bulat.',
            'id_laporan_induk.exists' => 'Laporan induk yang dirujuk tidak ditemukan dalam basis data.',

            'judul.required' => 'Kolom judul laporan wajib diisi.',
            'judul.string' => 'Kolom judul laporan harus berupa teks.',
            'judul.min' => 'Kolom judul laporan minimal terdiri atas :min karakter.',
            'judul.max' => 'Kolom judul laporan maksimal terdiri atas :max karakter.',

            'deskripsi.required' => 'Kolom deskripsi laporan wajib diisi.',
            'deskripsi.string' => 'Kolom deskripsi laporan harus berupa teks.',
            'deskripsi.min' => 'Kolom deskripsi laporan minimal terdiri atas :min karakter.',

            'latitude.required' => 'Kolom garis lintang (latitude) wajib diisi.',
            'latitude.numeric' => 'Kolom garis lintang (latitude) harus berupa angka.',
            'latitude.between' => 'Kolom garis lintang (latitude) harus berada pada rentang -90 sampai dengan 90.',

            'longitude.required' => 'Kolom garis bujur (longitude) wajib diisi.',
            'longitude.numeric' => 'Kolom garis bujur (longitude) harus berupa angka.',
            'longitude.between' => 'Kolom garis bujur (longitude) harus berada pada rentang -180 sampai dengan 180.',

            'alamat_teks.string' => 'Kolom alamat lokasi harus berupa teks.',
            'alamat_teks.max' => 'Kolom alamat lokasi maksimal terdiri atas :max karakter.',

            'ai_label.string' => 'Kolom label kecerdasan buatan harus berupa teks.',
            'ai_label.max' => 'Kolom label kecerdasan buatan maksimal terdiri atas :max karakter.',

            'ai_confidence.numeric' => 'Kolom tingkat keyakinan kecerdasan buatan harus berupa angka.',
            'ai_confidence.between' => 'Kolom tingkat keyakinan kecerdasan buatan harus berada pada rentang 0 sampai dengan 1.',
        ];
    }
}