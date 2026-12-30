<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notifikasi extends Model
{
    public $timestamps = false;
    protected $table = 'notifikasi';
    protected $primaryKey = 'id_notifikasi';

    protected $fillable = [
        'id_user',
        'id_laporan',
        'tipe',
        'judul',
        'isi',
        'data',
        'sudah_dibaca',
        'dibaca_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'sudah_dibaca' => 'boolean',
            'dibaca_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(Laporan::class, 'id_laporan', 'id_laporan');
    }
}