<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KategoriLaporan extends Model
{
    public $timestamps = false;

    protected $table = 'kategori_laporan';

    protected $primaryKey = 'id_kategori';

    protected $fillable = [
        'id_instansi',
        'nama_kategori',
        'deskripsi',
        'ai_label',
        'ikon',
    ];

    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class, 'id_instansi', 'id_instansi');
    }

    public function laporan(): HasMany
    {
        return $this->hasMany(Laporan::class, 'id_kategori', 'id_kategori');
    }
}
