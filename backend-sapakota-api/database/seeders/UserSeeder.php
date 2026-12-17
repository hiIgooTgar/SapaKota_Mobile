<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Models\Instansi;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $dpu = Instansi::query()->where('kode', 'DPU')->first();
        $dishub = Instansi::query()->where('kode', 'DISHUB')->first();
        $dlh = Instansi::query()->where('kode', 'DLH')->first();

        $users = [
            [
                'firebase_uid' => 'fb_uid_admin_001',
                'id_instansi' => null,
                'nama_lengkap' => 'Admin SapaKota',
                'email' => 'admin@sapakota.id',
                'password' => 'Admin123!',
                'no_hp' => '081234560001',
                'kelurahan' => 'Purwokerto Lor',
                'rt_rw' => '0102',
                'role' => 'admin',
                'status' => 'aktif',
                'foto_profil' => null,
                'fcm_token' => 'dummy_fcm_token_admin_001',
            ],

            [
                'firebase_uid' => 'fb_uid_petugas_pu_001',
                'id_instansi' => $dpu?->id_instansi,
                'nama_lengkap' => 'Agus Pratama (PU)',
                'email' => 'petugas.pu@sapakota.id',
                'password' => 'Petugas123!',
                'no_hp' => '081234560002',
                'kelurahan' => 'Bancarkembar',
                'rt_rw' => '0205',
                'role' => 'petugas',
                'status' => 'aktif',
                'foto_profil' => null,
                'fcm_token' => 'dummy_fcm_token_petugas_pu_001',
            ],
            [
                'firebase_uid' => 'fb_uid_petugas_dishub_001',
                'id_instansi' => $dishub?->id_instansi,
                'nama_lengkap' => 'Rizky Hidayat (Dishub)',
                'email' => 'petugas.dishub@sapakota.id',
                'password' => 'Petugas123!',
                'no_hp' => '081234560003',
                'kelurahan' => 'Grendeng',
                'rt_rw' => '0301',
                'role' => 'petugas',
                'status' => 'aktif',
                'foto_profil' => null,
                'fcm_token' => 'dummy_fcm_token_petugas_dishub_001',
            ],
            [
                'firebase_uid' => 'fb_uid_petugas_dlh_001',
                'id_instansi' => $dlh?->id_instansi,
                'nama_lengkap' => 'Dewi Lestari (DLH)',
                'email' => 'petugas.dlh@sapakota.id',
                'password' => 'Petugas123!',
                'no_hp' => '081234560004',
                'kelurahan' => 'Kober',
                'rt_rw' => '0403',
                'role' => 'petugas',
                'status' => 'aktif',
                'foto_profil' => null,
                'fcm_token' => 'dummy_fcm_token_petugas_dlh_001',
            ],

            [
                'firebase_uid' => 'fb_uid_warga_001',
                'id_instansi' => null,
                'nama_lengkap' => 'Budi Santoso',
                'email' => 'warga1@sapakota.id',
                'password' => 'Warga123!',
                'no_hp' => '081234560005',
                'kelurahan' => 'Purwokerto Wetan',
                'rt_rw' => '0104',
                'role' => 'warga',
                'status' => 'aktif',
                'foto_profil' => null,
                'fcm_token' => 'dummy_fcm_token_warga_001',
            ],
            [
                'firebase_uid' => 'fb_uid_warga_002',
                'id_instansi' => null,
                'nama_lengkap' => 'Siti Aminah',
                'email' => 'warga2@sapakota.id',
                'password' => 'Warga123!',
                'no_hp' => '081234560006',
                'kelurahan' => 'Karangwangkal',
                'rt_rw' => '0502',
                'role' => 'warga',
                'status' => 'aktif',
                'foto_profil' => null,
                'fcm_token' => 'dummy_fcm_token_warga_002',
            ],
            [
                'firebase_uid' => 'fb_uid_warga_nonaktif_001',
                'id_instansi' => null,
                'nama_lengkap' => 'Warga Nonaktif Uji',
                'email' => 'nonaktif@sapakota.id',
                'password' => 'Warga123!',
                'no_hp' => '081234560007',
                'kelurahan' => 'Teluk',
                'rt_rw' => '0201',
                'role' => 'warga',
                'status' => 'nonaktif',
                'foto_profil' => null,
                'fcm_token' => null,
            ],
        ];

        foreach ($users as $data) {
            $email = $data['email'];
            unset($data['email']);

            User::query()->updateOrCreate(
                ['email' => $email],
                $data
            );
        }
    }
}
