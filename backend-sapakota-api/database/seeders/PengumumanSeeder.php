<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PengumumanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $adminId = DB::table('users')->where('email', 'admin@sapakota.id')->value('id_user');

        $rows = [
            [
                'id_user' => $adminId,
                'judul' => 'Pemeliharaan Rutin Saluran Air Purwokerto',
                'slug' => 'pemeliharaan-rutin-saluran-air',
                'ringkasan' => 'Normalisasi drainase dilaksanakan di ruas jalan utama untuk mencegah genangan musim hujan.',
                'isi' => 'Pemerintah kota bersama DPUPR dan BPBD melaksanakan pembersihan sedimen serta sampah pada saluran drainase utama. Warga diimbau tidak membuang sampah ke selokan.',
                'gambar' => 'pengumuman/pemeliharaan_drainase.jpg',
                'status_publikasi' => 'publish',
                'tgl_terbit' => $now->toDateString(),
                'created_at' => $now->copy()->subDays(2),
                'updated_at' => $now,
            ],
            [
                'id_user' => $adminId,
                'judul' => 'Jadwal Perbaikan Lampu PJU Bulan Ini',
                'slug' => 'jadwal-perbaikan-lampu-pju',
                'ringkasan' => 'Daftar ruas jalan prioritas penggantian lampu penerangan jalan umum oleh Dishub.',
                'isi' => 'Dinas Perhubungan menjadwalkan penggantian lampu PJU yang padam di area Simpang Berkoh, Jl. Gerilya, dan Jl. Kampus secara bertahap.',
                'gambar' => 'pengumuman/perbaikan_pju.jpg',
                'status_publikasi' => 'publish',
                'tgl_terbit' => $now->copy()->subDay()->toDateString(),
                'created_at' => $now->copy()->subDays(3),
                'updated_at' => $now->copy()->subDay(),
            ],
            [
                'id_user' => $adminId,
                'judul' => 'Panduan Pengajuan Laporan yang Efektif',
                'slug' => 'panduan-pengajuan-laporan-efektif',
                'ringkasan' => 'Draf panduan foto dan titik lokasi agar laporan lebih cepat diverifikasi.',
                'isi' => 'Pastikan mengunggah minimal satu foto yang jelas, menyalakan GPS, serta menulis patokan lokasi pada deskripsi agar petugas mudah menemukan titik masalah.',
                'gambar' => null,
                'status_publikasi' => 'draft',
                'tgl_terbit' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        DB::table('pengumuman')->upsert(
            $rows,
            ['slug'],
            ['judul', 'ringkasan', 'isi', 'gambar', 'status_publikasi', 'tgl_terbit', 'updated_at']
        );
    }
}