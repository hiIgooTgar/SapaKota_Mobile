<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LaporanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $userIds = DB::table('users')->orderBy('id_user')->pluck('id_user')->values();
        $kategoriIds = DB::table('kategori_laporan')->orderBy('id_kategori')->pluck('id_kategori')->values();

        $rows = [
            [
                'client_uuid' => (string) Str::uuid(),
                'id_user' => $userIds[3],
                'id_kategori' => $kategoriIds[0],
                'id_laporan_induk' => null,
                'judul' => 'Lubang jalan cukup dalam di Jl. HR Bunyamin',
                'deskripsi' => 'Terdapat lubang aspal selebar sekitar 1 meter di lajur kiri dekat simpang.',
                'latitude' => -7.4051200,
                'longitude' => 109.2398100,
                'alamat_teks' => 'Jl. HR Bunyamin, Purwokerto Utara',
                'status' => 'diverifikasi',
                'ai_label' => 'pothole',
                'ai_confidence' => 0.942,
                'ai_dikoreksi' => false,
                'ai_label_koreksi' => null,
                'created_at' => $now->copy()->subDays(4),
                'updated_at' => $now->copy()->subDays(3),
                'verified_at' => $now->copy()->subDays(3),
                'completed_at' => null,
                'deleted_at' => null,
            ],
            [
                'client_uuid' => (string) Str::uuid(),
                'id_user' => $userIds[4],
                'id_kategori' => $kategoriIds[1],
                'id_laporan_induk' => null,
                'judul' => 'Sampah menumpuk di sisi saluran Grendeng',
                'deskripsi' => 'Tumpukan karung sampah sudah tiga hari belum terangkut petugas.',
                'latitude' => -7.3974100,
                'longitude' => 109.2435500,
                'alamat_teks' => 'Jl. Kampus, Grendeng, Purwokerto',
                'status' => 'diproses',
                'ai_label' => 'garbage',
                'ai_confidence' => 0.895,
                'ai_dikoreksi' => false,
                'ai_label_koreksi' => null,
                'created_at' => $now->copy()->subDays(3),
                'updated_at' => $now->copy()->subDays(1),
                'verified_at' => $now->copy()->subDays(2),
                'completed_at' => null,
                'deleted_at' => null,
            ],
            [
                'client_uuid' => (string) Str::uuid(),
                'id_user' => $userIds[3],
                'id_kategori' => $kategoriIds[2],
                'id_laporan_induk' => null,
                'judul' => 'Tiga titik PJU padam di Jl. Jenderal Sudirman',
                'deskripsi' => 'Area pejalan kaki gelap pada malam hari sehingga rawan kecelakaan.',
                'latitude' => -7.4243200,
                'longitude' => 109.2301400,
                'alamat_teks' => 'Jl. Jenderal Sudirman, Purwokerto Barat',
                'status' => 'selesai',
                'ai_label' => 'streetlight',
                'ai_confidence' => 0.918,
                'ai_dikoreksi' => false,
                'ai_label_koreksi' => null,
                'created_at' => $now->copy()->subDays(7),
                'updated_at' => $now->copy()->subDays(2),
                'verified_at' => $now->copy()->subDays(6),
                'completed_at' => $now->copy()->subDays(2),
                'deleted_at' => null,
            ],
            [
                'client_uuid' => (string) Str::uuid(),
                'id_user' => $userIds[4],
                'id_kategori' => $kategoriIds[3],
                'id_laporan_induk' => null,
                'judul' => 'Lapak menutup akses trotoar alun-alun',
                'deskripsi' => 'Pedagang menggunakan seluruh badan trotoar sehingga warga turun ke jalan.',
                'latitude' => -7.4258900,
                'longitude' => 109.2347600,
                'alamat_teks' => 'Jl. Masjid, Purwokerto Lor',
                'status' => 'menunggu',
                'ai_label' => 'public_order',
                'ai_confidence' => 0.774,
                'ai_dikoreksi' => true,
                'ai_label_koreksi' => 'public_order',
                'created_at' => $now->copy()->subHours(18),
                'updated_at' => $now->copy()->subHours(18),
                'verified_at' => null,
                'completed_at' => null,
                'deleted_at' => null,
            ],
            [
                'client_uuid' => (string) Str::uuid(),
                'id_user' => $userIds[3],
                'id_kategori' => $kategoriIds[4],
                'id_laporan_induk' => null,
                'judul' => 'Air menggenang setelah hujan di Jl. Merdeka',
                'deskripsi' => 'Saluran tertutup lumpur dan ranting sehingga air meluap ke badan jalan.',
                'latitude' => -7.4310500,
                'longitude' => 109.2289200,
                'alamat_teks' => 'Jl. Merdeka, Purwokerto Selatan',
                'status' => 'ditolak',
                'ai_label' => 'flooding',
                'ai_confidence' => 0.612,
                'ai_dikoreksi' => false,
                'ai_label_koreksi' => null,
                'created_at' => $now->copy()->subDays(5),
                'updated_at' => $now->copy()->subDays(4),
                'verified_at' => null,
                'completed_at' => null,
                'deleted_at' => null,
            ],
        ];

        foreach ($rows as $row) {
            DB::table('laporan')->updateOrInsert(
                ['judul' => $row['judul']],
                $row
            );
        }
    }
}