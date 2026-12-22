<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Instansi extends Model
{
    public $timestamps = false;

    protected $table = 'instansi';

    protected $primaryKey = 'id_instansi';

    protected $fillable = [
        'nama_instansi',
        'kode',
        'kontak',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'id_instansi', 'id_instansi');
    }

    public function kategoriLaporan(): HasMany
    {
        return $this->hasMany(KategoriLaporan::class, 'id_instansi', 'id_instansi');
    }
}
