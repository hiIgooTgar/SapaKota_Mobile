<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PenugasanLaporanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporan = DB::table('laporan')->pluck('id_laporan', 'kode_laporan');
        $instansi = DB::table('instansi')->pluck('id_instansi', 'kode');
        $users = DB::table('users')->pluck('id_user', 'email');

        $rows = [
            [
                'id_laporan' => $laporan['SPK-20261226-0001'],
                'id_instansi' => $instansi['DPUPR'],
                'id_petugas' => $users['petugas.pu@sapakota.id'],
                'id_admin' => $users['admin@sapakota.id'],
                'catatan_penugasan' => 'Prioritaskan penambalan aspal karena berada di jalur padat mahasiswa.',
                'alasan_penolakan' => null,
                'status_penugasan' => 'selesai',
                'ditugaskan_at' => $now->copy()->subDays(5),
                'diterima_at' => $now->copy()->subDays(4),
                'selesai_at' => $now->copy()->subDays(1),
                'updated_at' => $now->copy()->subDays(1),
            ],
            [
                'id_laporan' => $laporan['SPK-20261226-0002'],
                'id_instansi' => $instansi['DLH'],
                'id_petugas' => $users['petugas.lh@sapakota.id'],
                'id_admin' => $users['admin@sapakota.id'],
                'catatan_penugasan' => 'Kirim armada pengangkut sampah dan pasang imbauan larangan buang sampah.',
                'alasan_penolakan' => null,
                'status_penugasan' => 'diterima',
                'ditugaskan_at' => $now->copy()->subDays(2),
                'diterima_at' => $now->copy()->subDay(),
                'selesai_at' => null,
                'updated_at' => $now->copy()->subDay(),
            ],
            [
                'id_laporan' => $laporan['SPK-20261226-0003'],
                'id_instansi' => $instansi['DISHUB'],
                'id_petugas' => $users['petugas.dishub@sapakota.id'],
                'id_admin' => $users['admin@sapakota.id'],
                'catatan_penugasan' => 'Cek jaringan kabel PJU dan ganti bohlam di simpang Berkoh.',
                'alasan_penolakan' => null,
                'status_penugasan' => 'ditugaskan',
                'ditugaskan_at' => $now->copy()->subHours(10),
                'diterima_at' => null,
                'selesai_at' => null,
                'updated_at' => $now->copy()->subHours(10),
            ],
        ];

        foreach ($rows as $row) {
            DB::table('penugasan_laporan')->updateOrInsert(
                [
                    'id_laporan' => $row['id_laporan'],
                    'id_petugas' => $row['id_petugas'],
                ],
                $row
            );
        }
    }
}