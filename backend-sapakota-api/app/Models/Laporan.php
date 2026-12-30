<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Laporan extends Model
{
    use SoftDeletes;
    protected $table = 'laporan';
    protected $primaryKey = 'id_laporan';

    protected $fillable = [
        'client_uuid',
        'kode_laporan',
        'id_user',
        'id_kategori',
        'id_laporan_induk',
        'judul',
        'deskripsi',
        'latitude',
        'longitude',
        'alamat_teks',
        'status',
        'prioritas',
        'ai_label',
        'ai_confidence',
        'ai_dikoreksi',
        'ai_label_koreksi',
        'alasan_penolakan',
        'verified_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'ai_confidence' => 'decimal:3',
            'ai_dikoreksi' => 'boolean',
            'verified_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriLaporan::class, 'id_kategori', 'id_kategori');
    }

    public function laporanInduk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'id_laporan_induk', 'id_laporan');
    }

    public function laporanTurunan(): HasMany
    {
        return $this->hasMany(self::class, 'id_laporan_induk', 'id_laporan');
    }

    public function lampiran(): HasMany
    {
        return $this->hasMany(LampiranLaporan::class, 'id_laporan', 'id_laporan');
    }

    public function penugasan(): HasMany
    {
        return $this->hasMany(PenugasanLaporan::class, 'id_laporan', 'id_laporan');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(StatusLog::class, 'id_laporan', 'id_laporan');
    }

    public function dukungan(): HasMany
    {
        return $this->hasMany(Dukungan::class, 'id_laporan', 'id_laporan');
    }
}