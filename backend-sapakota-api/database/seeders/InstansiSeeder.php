<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InstansiSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rows = [
            ['nama_instansi' => 'Dinas Pekerjaan Umum dan Penataan Ruang', 'kode' => 'DPUPR', 'kontak' => '0281-630001', 'created_at' => $now],
            ['nama_instansi' => 'Dinas Lingkungan Hidup', 'kode' => 'DLH', 'kontak' => '0281-630002', 'created_at' => $now],
            ['nama_instansi' => 'Dinas Perhubungan', 'kode' => 'DISHUB', 'kontak' => '0281-630003', 'created_at' => $now],
            ['nama_instansi' => 'Satuan Polisi Pamong Praja', 'kode' => 'SATPOLPP', 'kontak' => '0281-630004', 'created_at' => $now],
            ['nama_instansi' => 'Badan Penanggulangan Bencana Daerah', 'kode' => 'BPBD', 'kontak' => '0281-630005', 'created_at' => $now],
        ];

        DB::table('instansi')->upsert($rows, ['kode'], ['nama_instansi', 'kontak']);
    }
}