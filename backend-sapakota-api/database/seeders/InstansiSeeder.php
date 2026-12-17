<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InstansiSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = now();

        $instansiList = [
            [
                'nama_instansi' => 'Dinas Pekerjaan Umum (PU)',
                'kode' => 'DPU',
                'kontak' => '0281-632101',
                'created_at' => $now,
            ],
            [
                'nama_instansi' => 'Dinas Perhubungan',
                'kode' => 'DISHUB',
                'kontak' => '0281-632102',
                'created_at' => $now,
            ],
            [
                'nama_instansi' => 'Dinas Lingkungan Hidup',
                'kode' => 'DLH',
                'kontak' => '0281-632103',
                'created_at' => $now,
            ],
            [
                'nama_instansi' => 'Dinas Tata Kota & Fasilitas Umum',
                'kode' => 'DTKFU',
                'kontak' => '0281-632104',
                'created_at' => $now,
            ],
        ];

        foreach ($instansiList as $item) {
            DB::table('instansi')->updateOrInsert(
                ['kode' => $item['kode']],
                [
                    'nama_instansi' => $item['nama_instansi'],
                    'kontak' => $item['kontak'],
                    'created_at' => $item['created_at'],
                ]
            );
        }
    }
}
