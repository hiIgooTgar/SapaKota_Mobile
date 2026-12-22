<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PenugasanLaporanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporanIds = DB::table('laporan')->orderBy('id_laporan')->pluck('id_laporan')->values();
        $instansiIds = DB::table('instansi')->orderBy('id_instansi')->pluck('id_instansi')->values();
        $adminId = DB::table('users')->where('role', 'admin')->value('id_user');
        $petugasIds = DB::table('users')->where('role', 'petugas')->orderBy('id_user')->pluck('id_user')->values();

        $rows = [
            [
                'id_laporan' => $laporanIds[0],
                'id_instansi' => $instansiIds[0],
                'id_petugas' => $petugasIds[0],
                'id_admin' => $adminId,
                'catatan_penugasan' => 'Survei kedalaman lubang dan estimasi tambal aspal.',
                'status_penugasan' => 'diterima',
                'ditugaskan_at' => $now->copy()->subDays(3),
                'selesai_at' => null,
            ],
            [
                'id_laporan' => $laporanIds[1],
                'id_instansi' => $instansiIds[1],
                'id_petugas' => $petugasIds[1] ?? $petugasIds[0],
                'id_admin' => $adminId,
                'catatan_penugasan' => 'Kerahkan armada angkut sampah ke lokasi.',
                'status_penugasan' => 'ditugaskan',
                'ditugaskan_at' => $now->copy()->subDays(2),
                'selesai_at' => null,
            ],
            [
                'id_laporan' => $laporanIds[2],
                'id_instansi' => $instansiIds[2],
                'id_petugas' => $petugasIds[0],
                'id_admin' => $adminId,
                'catatan_penugasan' => 'Penggantian modul lampu PJU yang padam.',
                'status_penugasan' => 'selesai',
                'ditugaskan_at' => $now->copy()->subDays(6),
                'selesai_at' => $now->copy()->subDays(2),
            ],
            [
                'id_laporan' => $laporanIds[3],
                'id_instansi' => $instansiIds[3],
                'id_petugas' => $petugasIds[1] ?? $petugasIds[0],
                'id_admin' => $adminId,
                'catatan_penugasan' => 'Penertiban persuasif di area trotoar.',
                'status_penugasan' => 'ditugaskan',
                'ditugaskan_at' => $now->copy()->subHours(12),
                'selesai_at' => null,
            ],
            [
                'id_laporan' => $laporanIds[4],
                'id_instansi' => $instansiIds[4],
                'id_petugas' => $petugasIds[0],
                'id_admin' => $adminId,
                'catatan_penugasan' => 'Dibatalkan karena laporan duplikat/tidak valid.',
                'status_penugasan' => 'dibatalkan',
                'ditugaskan_at' => $now->copy()->subDays(4),
                'selesai_at' => $now->copy()->subDays(4),
            ],
        ];

        DB::table('penugasan_laporan')->insertOrIgnore($rows);
    }
}