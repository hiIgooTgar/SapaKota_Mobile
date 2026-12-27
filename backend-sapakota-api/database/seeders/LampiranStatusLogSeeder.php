<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LampiranStatusLogSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporan1Id = DB::table('laporan')->where('kode_laporan', 'SPK-20261226-0001')->value('id_laporan');
        $logSelesaiId = DB::table('status_log')
            ->where('id_laporan', $laporan1Id)
            ->where('status_baru', 'selesai')
            ->value('id_log');

        if (! $logSelesaiId) {
            return;
        }

        $rows = [
            [
                'id_log' => $logSelesaiId,
                'disk' => 'public',
                'nama_file' => 'bukti_penambalan_selesai_1.jpg',
                'path_file' => 'status_log/' . $logSelesaiId . '/bukti_penambalan_selesai_1.jpg',
                'mime_type' => 'image/jpeg',
                'jenis_file' => 'foto',
                'ukuran_file' => 765432,
                'created_at' => $now->copy()->subDays(1),
            ],
            [
                'id_log' => $logSelesaiId,
                'disk' => 'public',
                'nama_file' => 'bukti_penambalan_selesai_2.jpg',
                'path_file' => 'status_log/' . $logSelesaiId . '/bukti_penambalan_selesai_2.jpg',
                'mime_type' => 'image/jpeg',
                'jenis_file' => 'foto',
                'ukuran_file' => 698210,
                'created_at' => $now->copy()->subDays(1),
            ],
        ];

        foreach ($rows as $row) {
            DB::table('lampiran_status_log')->updateOrInsert(
                [
                    'id_log' => $row['id_log'],
                    'nama_file' => $row['nama_file'],
                ],
                $row
            );
        }
    }
}