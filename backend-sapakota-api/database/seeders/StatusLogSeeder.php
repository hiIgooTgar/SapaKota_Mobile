<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StatusLogSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporan = DB::table('laporan')->pluck('id_laporan', 'kode_laporan');
        $users = DB::table('users')->pluck('id_user', 'email');

        $rows = [
            [
                'id_laporan' => $laporan['SPK-20261226-0001'],
                'id_pengubah' => null,
                'sumber_perubahan' => 'system',
                'status_lama' => null,
                'status_baru' => 'menunggu',
                'catatan' => 'Laporan baru berhasil diterima oleh sistem SapaKota.',
                'metadata' => json_encode(['ai_label' => 'pothole', 'ai_confidence' => 0.965]),
                'created_at' => $now->copy()->subDays(6),
            ],
            [
                'id_laporan' => $laporan['SPK-20261226-0001'],
                'id_pengubah' => $users['admin@sapakota.id'],
                'sumber_perubahan' => 'admin',
                'status_lama' => 'menunggu',
                'status_baru' => 'diverifikasi',
                'catatan' => 'Laporan valid dan diteruskan ke DPUPR.',
                'metadata' => json_encode(['prioritas' => 'tinggi']),
                'created_at' => $now->copy()->subDays(5),
            ],
            [
                'id_laporan' => $laporan['SPK-20261226-0001'],
                'id_pengubah' => $users['petugas.pu@sapakota.id'],
                'sumber_perubahan' => 'petugas',
                'status_lama' => 'diverifikasi',
                'status_baru' => 'diproses',
                'catatan' => 'Tim lapangan mulai melakukan penambalan aspal.',
                'metadata' => null,
                'created_at' => $now->copy()->subDays(3),
            ],
            [
                'id_laporan' => $laporan['SPK-20261226-0001'],
                'id_pengubah' => $users['petugas.pu@sapakota.id'],
                'sumber_perubahan' => 'petugas',
                'status_lama' => 'diproses',
                'status_baru' => 'selesai',
                'catatan' => 'Penambalan lubang jalan selesai dan jalan sudah aman dilalui.',
                'metadata' => json_encode(['bukti_selesai' => true]),
                'created_at' => $now->copy()->subDays(1),
            ],
            [
                'id_laporan' => $laporan['SPK-20261226-0002'],
                'id_pengubah' => $users['admin@sapakota.id'],
                'sumber_perubahan' => 'admin',
                'status_lama' => 'menunggu',
                'status_baru' => 'diverifikasi',
                'catatan' => 'Diteruskan ke DLH untuk penanganan pengangkutan sampah.',
                'metadata' => null,
                'created_at' => $now->copy()->subDays(2),
            ],
            [
                'id_laporan' => $laporan['SPK-20261226-0002'],
                'id_pengubah' => $users['petugas.lh@sapakota.id'],
                'sumber_perubahan' => 'petugas',
                'status_lama' => 'diverifikasi',
                'status_baru' => 'diproses',
                'catatan' => 'Armada truk sampah sedang menuju lokasi.',
                'metadata' => null,
                'created_at' => $now->copy()->subDay(),
            ],
            [
                'id_laporan' => $laporan['SPK-20261226-0003'],
                'id_pengubah' => $users['admin@sapakota.id'],
                'sumber_perubahan' => 'admin',
                'status_lama' => 'menunggu',
                'status_baru' => 'diverifikasi',
                'catatan' => 'Koreksi label AI dari pothole ke streetlight. Diteruskan ke Dishub.',
                'metadata' => json_encode(['ai_dikoreksi' => true, 'ai_label_koreksi' => 'streetlight']),
                'created_at' => $now->copy()->subHours(12),
            ],
            [
                'id_laporan' => $laporan['SPK-20261226-0005'],
                'id_pengubah' => $users['admin@sapakota.id'],
                'sumber_perubahan' => 'admin',
                'status_lama' => 'menunggu',
                'status_baru' => 'ditolak',
                'catatan' => 'Bukti lampiran belum memadai dan titik lokasi tidak spesifik.',
                'metadata' => null,
                'created_at' => $now->copy()->subDays(3),
            ],
        ];

        foreach ($rows as $row) {
            DB::table('status_log')->updateOrInsert(
                [
                    'id_laporan' => $row['id_laporan'],
                    'status_baru' => $row['status_baru'],
                ],
                $row
            );
        }
    }
}