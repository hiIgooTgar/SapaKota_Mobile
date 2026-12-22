<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NotifikasiSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $userIds = DB::table('users')->orderBy('id_user')->pluck('id_user')->values();
        $laporanIds = DB::table('laporan')->orderBy('id_laporan')->pluck('id_laporan')->values();

        $rows = [
            [
                'id_user' => $userIds[3],
                'id_laporan' => $laporanIds[0],
                'judul' => 'Laporan Diverifikasi',
                'isi' => 'Laporan jalan rusak Anda telah diverifikasi dan diteruskan ke instansi terkait.',
                'sudah_dibaca' => true,
                'created_at' => $now->copy()->subDays(3),
            ],
            [
                'id_user' => $userIds[4],
                'id_laporan' => $laporanIds[1],
                'judul' => 'Laporan Sedang Diproses',
                'isi' => 'Petugas DLH sedang menangani laporan tumpukan sampah.',
                'sudah_dibaca' => false,
                'created_at' => $now->copy()->subDays(1),
            ],
            [
                'id_user' => $userIds[3],
                'id_laporan' => $laporanIds[2],
                'judul' => 'Laporan Selesai Ditangani',
                'isi' => 'Perbaikan lampu PJU telah selesai dilakukan.',
                'sudah_dibaca' => true,
                'created_at' => $now->copy()->subDays(2),
            ],
            [
                'id_user' => $userIds[4],
                'id_laporan' => $laporanIds[3],
                'judul' => 'Laporan Diterima Sistem',
                'isi' => 'Laporan ketertiban umum telah tercatat dan menunggu verifikasi.',
                'sudah_dibaca' => false,
                'created_at' => $now->copy()->subHours(16),
            ],
            [
                'id_user' => $userIds[3],
                'id_laporan' => $laporanIds[4],
                'judul' => 'Pembaruan Status Laporan',
                'isi' => 'Laporan genangan air ditandai ditolak oleh administrator.',
                'sudah_dibaca' => false,
                'created_at' => $now->copy()->subDays(4),
            ],
        ];

        DB::table('notifikasi')->insertOrIgnore($rows);
    }
}