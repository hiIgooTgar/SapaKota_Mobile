<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenugasanLaporan extends Model
{
    public $timestamps = false;
    protected $table = 'penugasan_laporan';
    protected $primaryKey = 'id_penugasan';

    protected $fillable = [
        'id_laporan',
        'id_instansi',
        'id_petugas',
        'id_admin',
        'catatan_penugasan',
        'alasan_penolakan',
        'status_penugasan',
        'ditugaskan_at',
        'diterima_at',
        'selesai_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'ditugaskan_at' => 'datetime',
            'diterima_at' => 'datetime',
            'selesai_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(Laporan::class, 'id_laporan', 'id_laporan');
    }

    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class, 'id_instansi', 'id_instansi');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_petugas', 'id_user');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_admin', 'id_user');
    }
}
