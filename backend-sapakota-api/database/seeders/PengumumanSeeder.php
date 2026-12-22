<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PengumumanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $adminId = DB::table('users')->where('role', 'admin')->value('id_user');

        $rows = [
            [
                'id_user' => $adminId,
                'judul' => 'Jadwal Pemeliharaan Drainase Jelang Musim Hujan',
                'isi' => 'Pembersihan saluran air utama akan dilaksanakan bertahap di seluruh kelurahan.',
                'gambar' => 'pengumuman/' . Str::random(24) . '.jpg',
                'status_publikasi' => 'publish',
                'tgl_terbit' => $now->toDateString(),
                'created_at' => $now->copy()->subDays(5),
            ],
            [
                'id_user' => $adminId,
                'judul' => 'Imbauan Pemilahan Sampah Rumah Tangga',
                'isi' => 'Warga diharapkan memisahkan sampah organik dan anorganik sebelum jadwal pengangkutan.',
                'gambar' => 'pengumuman/' . Str::random(24) . '.jpg',
                'status_publikasi' => 'publish',
                'tgl_terbit' => $now->copy()->subDays(3)->toDateString(),
                'created_at' => $now->copy()->subDays(3),
            ],
            [
                'id_user' => $adminId,
                'judul' => 'Panduan Pelaporan Foto Lokasi Akurat',
                'isi' => 'Aktifkan GPS perangkat agar koordinat laporan terdeteksi tepat pada titik kejadian.',
                'gambar' => 'pengumuman/' . Str::random(24) . '.jpg',
                'status_publikasi' => 'publish',
                'tgl_terbit' => $now->copy()->subDays(1)->toDateString(),
                'created_at' => $now->copy()->subDays(1),
            ],
            [
                'id_user' => $adminId,
                'judul' => 'Rencana Uji Coba Penerangan Jalan Cerdas',
                'isi' => 'Draf informasi teknis penggantian lampu jalan pada koridor utama.',
                'gambar' => 'pengumuman/' . Str::random(24) . '.jpg',
                'status_publikasi' => 'draft',
                'tgl_terbit' => null,
                'created_at' => $now->copy()->subHours(12),
            ],
            [
                'id_user' => $adminId,
                'judul' => 'Arsip Kegiatan Kerja Bakti Triwulan I',
                'isi' => 'Rekapitulasi pelaksanaan kerja bakti bersama instansi dan masyarakat.',
                'gambar' => 'pengumuman/' . Str::random(24) . '.jpg',
                'status_publikasi' => 'arsip',
                'tgl_terbit' => $now->copy()->subMonths(3)->toDateString(),
                'created_at' => $now->copy()->subMonths(3),
            ],
        ];

        foreach ($rows as $row) {
            DB::table('pengumuman')->updateOrInsert(
                ['judul' => $row['judul']],
                $row
            );
        }
    }
}