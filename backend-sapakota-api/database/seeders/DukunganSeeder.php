<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DukunganSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporan = DB::table('laporan')->pluck('id_laporan', 'kode_laporan');
        $users = DB::table('users')->pluck('id_user', 'email');

        $rows = [
            ['id_laporan' => $laporan['SPK-20261226-0001'], 'id_user' => $users['warga2@sapakota.id'], 'created_at' => $now->copy()->subDays(4)],
            ['id_laporan' => $laporan['SPK-20261226-0002'], 'id_user' => $users['warga1@sapakota.id'], 'created_at' => $now->copy()->subDays(2)],
            ['id_laporan' => $laporan['SPK-20261226-0003'], 'id_user' => $users['warga2@sapakota.id'], 'created_at' => $now->copy()->subDay()],
            ['id_laporan' => $laporan['SPK-20261226-0004'], 'id_user' => $users['warga1@sapakota.id'], 'created_at' => $now->copy()->subHours(4)],
        ];

        DB::table('dukungan')->upsert(
            $rows,
            ['id_laporan', 'id_user'],
            ['created_at']
        );
    }
}