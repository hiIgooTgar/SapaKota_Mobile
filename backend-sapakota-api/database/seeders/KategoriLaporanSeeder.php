<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class KategoriLaporanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $instansi = DB::table('instansi')->pluck('id_instansi', 'kode');

        $rows = [
            [
                'kode_instansi' => 'DPUPR',
                'nama_kategori' => 'Jalan Rusak dan Berlubang',
                'slug' => 'jalan-rusak-dan-berlubang',
                'deskripsi' => 'Kerusakan permukaan jalan aspal atau beton, retak memanjang, atau lubang yang membahayakan pengguna.',
                'ai_label' => 'pothole',
                'ikon' => 'road',
                'prioritas_default' => 'tinggi',
                'status' => 'aktif',
            ],
            [
                'kode_instansi' => 'DLH',
                'nama_kategori' => 'Tumpukan Sampah Liar',
                'slug' => 'tumpukan-sampah-liar',
                'deskripsi' => 'Penumpukan sampah rumah tangga atau limbah di luar jadwal maupun di luar lokasi TPS resmi.',
                'ai_label' => 'garbage',
                'ikon' => 'trash',
                'prioritas_default' => 'sedang',
                'status' => 'aktif',
            ],
            [
                'kode_instansi' => 'DISHUB',
                'nama_kategori' => 'Lampu Penerangan Jalan Padam',
                'slug' => 'lampu-penerangan-jalan-padam',
                'deskripsi' => 'Lampu PJU mati, berkedip, atau tiang penerangan bermasalah pada ruas jalan utama maupun lingkungan.',
                'ai_label' => 'streetlight',
                'ikon' => 'lightbulb',
                'prioritas_default' => 'sedang',
                'status' => 'aktif',
            ],
            [
                'kode_instansi' => 'SATPOLPP',
                'nama_kategori' => 'Pelanggaran Ketertiban Umum',
                'slug' => 'pelanggaran-ketertiban-umum',
                'deskripsi' => 'Penggunaan trotoar, taman, atau fasilitas umum yang tidak sesuai peruntukan.',
                'ai_label' => 'public_order',
                'ikon' => 'shield',
                'prioritas_default' => 'rendah',
                'status' => 'aktif',
            ],
            [
                'kode_instansi' => 'BPBD',
                'nama_kategori' => 'Genangan dan Drainase Tersumbat',
                'slug' => 'genangan-dan-drainase-tersumbat',
                'deskripsi' => 'Saluran air atau gorong-gorong tersumbat sedimen, sampah, atau material yang memicu banjir lokal.',
                'ai_label' => 'flooding',
                'ikon' => 'water',
                'prioritas_default' => 'darurat',
                'status' => 'aktif',
            ],
        ];

        foreach ($rows as $row) {
            $idInstansi = $instansi[$row['kode_instansi']] ?? null;
            if (! $idInstansi) {
                continue;
            }

            $exists = DB::table('kategori_laporan')->where('slug', $row['slug'])->exists();

            $payload = [
                'id_instansi' => $idInstansi,
                'nama_kategori' => $row['nama_kategori'],
                'deskripsi' => $row['deskripsi'],
                'ai_label' => $row['ai_label'],
                'ikon' => $row['ikon'],
                'prioritas_default' => $row['prioritas_default'],
                'status' => $row['status'],
                'updated_at' => $now,
            ];

            if (! $exists) {
                $payload['created_at'] = $now;
            }

            DB::table('kategori_laporan')->updateOrInsert(
                ['slug' => $row['slug']],
                $payload
            );
        }
    }
}