<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DukunganSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporanIds = DB::table('laporan')->orderBy('id_laporan')->pluck('id_laporan')->values();
        $userIds = DB::table('users')->orderBy('id_user')->pluck('id_user')->values();

        $rows = [
            ['id_laporan' => $laporanIds[0], 'id_user' => $userIds[4], 'created_at' => $now],
            ['id_laporan' => $laporanIds[1], 'id_user' => $userIds[3], 'created_at' => $now],
            ['id_laporan' => $laporanIds[2], 'id_user' => $userIds[4], 'created_at' => $now],
            ['id_laporan' => $laporanIds[3], 'id_user' => $userIds[3], 'created_at' => $now],
            ['id_laporan' => $laporanIds[4], 'id_user' => $userIds[4], 'created_at' => $now],
        ];

        DB::table('dukungan')->upsert($rows, ['id_laporan', 'id_user'], ['created_at']);
    }
}