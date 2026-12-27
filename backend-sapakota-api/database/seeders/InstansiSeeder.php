<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InstansiSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rows = [
            [
                'nama_instansi' => 'Dinas Pekerjaan Umum dan Penataan Ruang',
                'kode' => 'DPUPR',
                'deskripsi' => 'Menangani perbaikan jalan, jembatan, drainase utama, dan infrastruktur publik.',
                'kontak' => '0281-630001',
                'email' => 'dpupr@sapakota.go.id',
                'alamat' => 'Jl. Jenderal Soedirman No. 101, Purwokerto',
                'logo' => 'instansi/DPUPR/logo_default.png',
                'status' => 'aktif',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nama_instansi' => 'Dinas Lingkungan Hidup',
                'kode' => 'DLH',
                'deskripsi' => 'Menangani pengangkutan sampah, kebersihan lingkungan, TPS liar, dan ruang terbuka hijau.',
                'kontak' => '0281-630002',
                'email' => 'dlh@sapakota.go.id',
                'alamat' => 'Jl. Komisaris Bambang Suprapto No. 45, Purwokerto',
                'logo' => 'instansi/DLH/logo_default.png',
                'status' => 'aktif',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nama_instansi' => 'Dinas Perhubungan',
                'kode' => 'DISHUB',
                'deskripsi' => 'Menangani penerangan jalan umum (PJU), rambu lalu lintas, marka jalan, dan parkir.',
                'kontak' => '0281-630003',
                'email' => 'dishub@sapakota.go.id',
                'alamat' => 'Jl. Gatot Subroto No. 88, Purwokerto',
                'logo' => 'instansi/DISHUB/logo_default.png',
                'status' => 'aktif',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nama_instansi' => 'Satuan Polisi Pamong Praja',
                'kode' => 'SATPOLPP',
                'deskripsi' => 'Menangani penertiban fasilitas umum, trotoar, PKL ilegal, dan ketertiban masyarakat.',
                'kontak' => '0281-630004',
                'email' => 'satpolpp@sapakota.go.id',
                'alamat' => 'Jl. Merdeka No. 12, Purwokerto',
                'logo' => 'instansi/SATPOLPP/logo_default.png',
                'status' => 'aktif',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nama_instansi' => 'Badan Penanggulangan Bencana Daerah',
                'kode' => 'BPBD',
                'deskripsi' => 'Menangani tanggap darurat banjir, pohon tumbang, tanah longsor, dan evakuasi awal.',
                'kontak' => '0281-630005',
                'email' => 'bpbd@sapakota.go.id',
                'alamat' => 'Jl. Prof. Dr. Suharso No. 27, Purwokerto',
                'logo' => 'instansi/BPBD/logo_default.png',
                'status' => 'aktif',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        DB::table('instansi')->upsert(
            $rows,
            ['kode'],
            ['nama_instansi', 'deskripsi', 'kontak', 'email', 'alamat', 'logo', 'status', 'updated_at']
        );
    }
}