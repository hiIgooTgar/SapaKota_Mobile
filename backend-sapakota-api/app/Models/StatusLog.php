<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StatusLog extends Model
{
    public $timestamps = false;
    protected $table = 'status_log';
    protected $primaryKey = 'id_log';

    protected $fillable = [
        'id_laporan',
        'id_pengubah',
        'sumber_perubahan',
        'status_lama',
        'status_baru',
        'catatan',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(Laporan::class, 'id_laporan', 'id_laporan');
    }

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengubah', 'id_user');
    }

    public function lampiran(): HasMany
    {
        return $this->hasMany(LampiranStatusLog::class, 'id_log', 'id_log');
    }
}