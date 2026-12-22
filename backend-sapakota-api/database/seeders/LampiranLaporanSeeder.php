<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LampiranLaporanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporanIds = DB::table('laporan')->orderBy('id_laporan')->pluck('id_laporan')->values();

        $rows = [];
        for ($i = 0; $i < 5; $i++) {
            $hash = Str::random(32);
            $rows[] = [
                'id_laporan' => $laporanIds[$i],
                'nama_file' => "bukti_laporan_{$hash}.jpg",
                'path_file' => "lampiran/laporan/{$laporanIds[$i]}/{$hash}.jpg",
                'mime_type' => 'image/jpeg',
                'ukuran_file' => 245000 + ($i * 65000),
                'urutan' => 1,
                'created_at' => $now,
            ];
        }

        DB::table('lampiran_laporan')->insertOrIgnore($rows);
    }
}