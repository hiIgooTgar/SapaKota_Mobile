<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $instansiIds = DB::table('instansi')->orderBy('id_instansi')->pluck('id_instansi')->values();
        $passwordHash = Hash::make('Password123');

        $users = [
            [
                'firebase_uid' => 'fb_' . Str::random(28),
                'id_instansi' => $instansiIds[0] ?? null,
                'nama_lengkap' => 'Admin SapaKota',
                'email' => 'admin@sapakota.id',
                'password' => $passwordHash,
                'no_hp' => '081200000001',
                'kelurahan' => 'Purwokerto Lor',
                'rt_rw' => '0102',
                'role' => 'admin',
                'status' => 'aktif',
                'foto_profil' => 'profiles/' . Str::random(24) . '.jpg',
                'fcm_token' => Str::random(64),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'firebase_uid' => 'fb_' . Str::random(28),
                'id_instansi' => $instansiIds[0] ?? null,
                'nama_lengkap' => 'Budi Santoso',
                'email' => 'petugas.pu@sapakota.id',
                'password' => $passwordHash,
                'no_hp' => '081200000002',
                'kelurahan' => 'Purwokerto Wetan',
                'rt_rw' => '0203',
                'role' => 'petugas',
                'status' => 'aktif',
                'foto_profil' => 'profiles/' . Str::random(24) . '.jpg',
                'fcm_token' => Str::random(64),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'firebase_uid' => 'fb_' . Str::random(28),
                'id_instansi' => $instansiIds[1] ?? null,
                'nama_lengkap' => 'Siti Rahmawati',
                'email' => 'petugas.lh@sapakota.id',
                'password' => $passwordHash,
                'no_hp' => '081200000003',
                'kelurahan' => 'Bancarkembar',
                'rt_rw' => '0301',
                'role' => 'petugas',
                'status' => 'aktif',
                'foto_profil' => 'profiles/' . Str::random(24) . '.jpg',
                'fcm_token' => Str::random(64),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'firebase_uid' => 'fb_' . Str::random(28),
                'id_instansi' => null,
                'nama_lengkap' => 'Rizky Pratama',
                'email' => 'warga1@sapakota.id',
                'password' => $passwordHash,
                'no_hp' => '081200000004',
                'kelurahan' => 'Grendeng',
                'rt_rw' => '0405',
                'role' => 'warga',
                'status' => 'aktif',
                'foto_profil' => 'profiles/' . Str::random(24) . '.jpg',
                'fcm_token' => Str::random(64),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'firebase_uid' => 'fb_' . Str::random(28),
                'id_instansi' => null,
                'nama_lengkap' => 'Nadia Kusuma',
                'email' => 'warga2@sapakota.id',
                'password' => $passwordHash,
                'no_hp' => '081200000005',
                'kelurahan' => 'Kober',
                'rt_rw' => '0502',
                'role' => 'warga',
                'status' => 'aktif',
                'foto_profil' => 'profiles/' . Str::random(24) . '.jpg',
                'fcm_token' => Str::random(64),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        DB::table('users')->upsert(
            $users,
            ['email'],
            ['id_instansi', 'nama_lengkap', 'no_hp', 'kelurahan', 'rt_rw', 'role', 'status', 'foto_profil', 'fcm_token', 'updated_at']
        );
    }
}