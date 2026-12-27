<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LampiranLaporanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporan = DB::table('laporan')->pluck('id_laporan', 'kode_laporan');

        $rows = [
            [
                'kode_laporan' => 'SPK-20261226-0001',
                'disk' => 'public',
                'nama_file' => 'lubang_depan_kampus_1.jpg',
                'path_file' => 'laporan/SPK-20261226-0001/lubang_depan_kampus_1.jpg',
                'thumbnail' => 'laporan/SPK-20261226-0001/thumb_1.jpg',
                'mime_type' => 'image/jpeg',
                'jenis_file' => 'foto',
                'ukuran_file' => 845120,
                'durasi_detik' => null,
                'urutan' => 1,
            ],
            [
                'kode_laporan' => 'SPK-20261226-0001',
                'disk' => 'public',
                'nama_file' => 'lubang_depan_kampus_2.jpg',
                'path_file' => 'laporan/SPK-20261226-0001/lubang_depan_kampus_2.jpg',
                'thumbnail' => 'laporan/SPK-20261226-0001/thumb_2.jpg',
                'mime_type' => 'image/jpeg',
                'jenis_file' => 'foto',
                'ukuran_file' => 792400,
                'durasi_detik' => null,
                'urutan' => 2,
            ],
            [
                'kode_laporan' => 'SPK-20261226-0001',
                'disk' => 'public',
                'nama_file' => 'kondisi_lalu_lintas.mp4',
                'path_file' => 'laporan/SPK-20261226-0001/kondisi_lalu_lintas.mp4',
                'thumbnail' => 'laporan/SPK-20261226-0001/thumb_video.jpg',
                'mime_type' => 'video/mp4',
                'jenis_file' => 'video',
                'ukuran_file' => 4520100,
                'durasi_detik' => 14,
                'urutan' => 3,
            ],
            [
                'kode_laporan' => 'SPK-20261226-0002',
                'disk' => 'public',
                'nama_file' => 'sampah_kober.jpg',
                'path_file' => 'laporan/SPK-20261226-0002/sampah_kober.jpg',
                'thumbnail' => 'laporan/SPK-20261226-0002/thumb_sampah.jpg',
                'mime_type' => 'image/jpeg',
                'jenis_file' => 'foto',
                'ukuran_file' => 912300,
                'durasi_detik' => null,
                'urutan' => 1,
            ],
            [
                'kode_laporan' => 'SPK-20261226-0003',
                'disk' => 'public',
                'nama_file' => 'pju_mati_berkoh.jpg',
                'path_file' => 'laporan/SPK-20261226-0003/pju_mati_berkoh.jpg',
                'thumbnail' => 'laporan/SPK-20261226-0003/thumb_pju.jpg',
                'mime_type' => 'image/jpeg',
                'jenis_file' => 'foto',
                'ukuran_file' => 640500,
                'durasi_detik' => null,
                'urutan' => 1,
            ],
            [
                'kode_laporan' => 'SPK-20261226-0004',
                'disk' => 'public',
                'nama_file' => 'drainase_tersumbat.jpg',
                'path_file' => 'laporan/SPK-20261226-0004/drainase_tersumbat.jpg',
                'thumbnail' => null,
                'mime_type' => 'image/jpeg',
                'jenis_file' => 'foto',
                'ukuran_file' => 1024800,
                'durasi_detik' => null,
                'urutan' => 1,
            ],
        ];

        foreach ($rows as $row) {
            $idLaporan = $laporan[$row['kode_laporan']] ?? null;
            if (! $idLaporan) {
                continue;
            }

            DB::table('lampiran_laporan')->updateOrInsert(
                [
                    'id_laporan' => $idLaporan,
                    'urutan' => $row['urutan'],
                ],
                [
                    'disk' => $row['disk'],
                    'nama_file' => $row['nama_file'],
                    'path_file' => $row['path_file'],
                    'thumbnail' => $row['thumbnail'],
                    'mime_type' => $row['mime_type'],
                    'jenis_file' => $row['jenis_file'],
                    'ukuran_file' => $row['ukuran_file'],
                    'durasi_detik' => $row['durasi_detik'],
                    'created_at' => $now,
                ]
            );
        }
    }
}