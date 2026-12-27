<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NotifikasiSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $laporan = DB::table('laporan')->pluck('id_laporan', 'kode_laporan');
        $users = DB::table('users')->pluck('id_user', 'email');

        $rows = [
            [
                'id_user' => $users['warga1@sapakota.id'],
                'id_laporan' => $laporan['SPK-20261226-0001'],
                'tipe' => 'status',
                'judul' => 'Laporan SPK-20261226-0001 Selesai',
                'isi' => 'Perbaikan jalan berlubang di depan kampus telah diselesaikan oleh petugas DPUPR.',
                'data' => json_encode(['kode_laporan' => 'SPK-20261226-0001', 'status' => 'selesai']),
                'sudah_dibaca' => true,
                'dibaca_at' => $now->copy()->subHours(20),
                'created_at' => $now->copy()->subDays(1),
            ],
            [
                'id_user' => $users['warga2@sapakota.id'],
                'id_laporan' => $laporan['SPK-20261226-0002'],
                'tipe' => 'status',
                'judul' => 'Laporan SPK-20261226-0002 Sedang Diproses',
                'isi' => 'Tim DLH sedang menuju lokasi tumpukan sampah di Jl. Kober Raya.',
                'data' => json_encode(['kode_laporan' => 'SPK-20261226-0002', 'status' => 'diproses']),
                'sudah_dibaca' => false,
                'dibaca_at' => null,
                'created_at' => $now->copy()->subDay(),
            ],
            [
                'id_user' => $users['petugas.dishub@sapakota.id'],
                'id_laporan' => $laporan['SPK-20261226-0003'],
                'tipe' => 'penugasan',
                'judul' => 'Tugas Baru: Lampu PJU Padam',
                'isi' => 'Anda ditugaskan menangani laporan SPK-20261226-0003 di Simpang Berkoh.',
                'data' => json_encode(['kode_laporan' => 'SPK-20261226-0003', 'aksi' => 'konfirmasi_penugasan']),
                'sudah_dibaca' => false,
                'dibaca_at' => null,
                'created_at' => $now->copy()->subHours(10),
            ],
            [
                'id_user' => $users['warga2@sapakota.id'],
                'id_laporan' => null,
                'tipe' => 'pengumuman',
                'judul' => 'Pemeliharaan Rutin Saluran Air',
                'isi' => 'Akan dilaksanakan normalisasi drainase di beberapa ruas jalan utama pekan ini.',
                'data' => json_encode(['slug' => 'pemeliharaan-rutin-saluran-air']),
                'sudah_dibaca' => false,
                'dibaca_at' => null,
                'created_at' => $now->copy()->subHours(5),
            ],
        ];

        foreach ($rows as $row) {
            DB::table('notifikasi')->updateOrInsert(
                [
                    'id_user' => $row['id_user'],
                    'judul' => $row['judul'],
                ],
                $row
            );
        }
    }
}