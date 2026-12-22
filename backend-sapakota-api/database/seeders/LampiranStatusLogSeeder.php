<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LampiranStatusLogSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $logIds = DB::table('status_log')->orderBy('id_log')->pluck('id_log')->values();

        $rows = [];
        for ($i = 0; $i < 5; $i++) {
            $hash = Str::random(32);
            $rows[] = [
                'id_log' => $logIds[$i],
                'nama_file' => "bukti_log_{$hash}.jpg",
                'path_file' => "lampiran/status_log/{$logIds[$i]}/{$hash}.jpg",
                'mime_type' => 'image/jpeg',
                'ukuran_file' => 180000 + ($i * 42000),
                'created_at' => $now,
            ];
        }

        DB::table('lampiran_status_log')->insertOrIgnore($rows);
    }
}