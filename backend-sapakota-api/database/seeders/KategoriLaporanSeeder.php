<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class KategoriLaporanSeeder extends Seeder
{
    public function run(): void
    {
        $instansiIds = DB::table('instansi')->orderBy('id_instansi')->pluck('id_instansi')->values();

        $rows = [
            [
                'id_instansi' => $instansiIds[0],
                'nama_kategori' => 'Jalan Rusak dan Berlubang',
                'deskripsi' => 'Kerusakan permukaan jalan aspal atau beton yang membahayakan pengguna.',
                'ai_label' => 'pothole',
                'ikon' => 'road',
            ],
            [
                'id_instansi' => $instansiIds[1],
                'nama_kategori' => 'Tumpukan Sampah Liar',
                'deskripsi' => 'Penumpukan sampah rumah tangga di luar jadwal atau lokasi TPS.',
                'ai_label' => 'garbage',
                'ikon' => 'trash',
            ],
            [
                'id_instansi' => $instansiIds[2],
                'nama_kategori' => 'Lampu Penerangan Jalan Padam',
                'deskripsi' => 'Lampu PJU mati pada ruas jalan utama maupun lingkungan warga.',
                'ai_label' => 'streetlight',
                'ikon' => 'lightbulb',
            ],
            [
                'id_instansi' => $instansiIds[3],
                'nama_kategori' => 'Pelanggaran Ketertiban Umum',
                'deskripsi' => 'Penggunaan trotoar atau fasilitas umum yang tidak sesuai peruntukan.',
                'ai_label' => 'public_order',
                'ikon' => 'shield',
            ],
            [
                'id_instansi' => $instansiIds[4],
                'nama_kategori' => 'Genangan dan Drainase Tersumbat',
                'deskripsi' => 'Saluran air tersumbat sedimen atau sampah yang memicu banjir lokal.',
                'ai_label' => 'flooding',
                'ikon' => 'water',
            ],
        ];

        foreach ($rows as $row) {
            DB::table('kategori_laporan')->updateOrInsert(
                ['nama_kategori' => $row['nama_kategori']],
                $row
            );
        }
    }
}