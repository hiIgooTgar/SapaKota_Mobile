<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pengumuman extends Model
{
    public $timestamps = false;
    protected $table = 'pengumuman';
    protected $primaryKey = 'id_pengumuman';

    protected $fillable = [
        'id_user',
        'judul',
        'slug',
        'ringkasan',
        'isi',
        'gambar',
        'status_publikasi',
        'tgl_terbit',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'tgl_terbit' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function penulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }
}