<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StatusLogSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporanIds = DB::table('laporan')->orderBy('id_laporan')->pluck('id_laporan')->values();
        $adminId = DB::table('users')->where('role', 'admin')->value('id_user');
        $petugasId = DB::table('users')->where('role', 'petugas')->value('id_user');

        $rows = [
            [
                'id_laporan' => $laporanIds[0],
                'id_pengubah' => null,
                'sumber_perubahan' => 'system',
                'status_lama' => null,
                'status_baru' => 'menunggu',
                'catatan' => 'Laporan masuk dari aplikasi mobile.',
                'created_at' => $now->copy()->subDays(4),
            ],
            [
                'id_laporan' => $laporanIds[0],
                'id_pengubah' => $adminId,
                'sumber_perubahan' => 'admin',
                'status_lama' => 'menunggu',
                'status_baru' => 'diverifikasi',
                'catatan' => 'Terverifikasi dan diteruskan ke DPUPR.',
                'created_at' => $now->copy()->subDays(3),
            ],
            [
                'id_laporan' => $laporanIds[1],
                'id_pengubah' => $petugasId,
                'sumber_perubahan' => 'petugas',
                'status_lama' => 'diverifikasi',
                'status_baru' => 'diproses',
                'catatan' => 'Tim pembersihan sedang menuju lokasi.',
                'created_at' => $now->copy()->subDays(1),
            ],
            [
                'id_laporan' => $laporanIds[2],
                'id_pengubah' => $petugasId,
                'sumber_perubahan' => 'petugas',
                'status_lama' => 'diproses',
                'status_baru' => 'selesai',
                'catatan' => 'Seluruh titik lampu sudah menyala normal.',
                'created_at' => $now->copy()->subDays(2),
            ],
            [
                'id_laporan' => $laporanIds[4],
                'id_pengubah' => $adminId,
                'sumber_perubahan' => 'admin',
                'status_lama' => 'menunggu',
                'status_baru' => 'ditolak',
                'catatan' => 'Lokasi tidak sesuai dengan cakupan data.',
                'created_at' => $now->copy()->subDays(4),
            ],
        ];

        DB::table('status_log')->insertOrIgnore($rows);
    }
}