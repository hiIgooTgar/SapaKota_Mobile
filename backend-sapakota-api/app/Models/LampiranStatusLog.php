<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class LampiranStatusLog extends Model
{
    public $timestamps = false;
    protected $table = 'lampiran_status_log';
    protected $primaryKey = 'id_lampiran';

    protected $fillable = [
        'id_log',
        'disk',
        'nama_file',
        'path_file',
        'mime_type',
        'jenis_file',
        'ukuran_file',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'ukuran_file' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function statusLog(): BelongsTo
    {
        return $this->belongsTo(StatusLog::class, 'id_log', 'id_log');
    }

    public function resolveFileUrl(): ?string
    {
        if ($this->path_file === null) {
            return null;
        }

        $trimmed = trim($this->path_file);
        if ($trimmed === '') {
            return null;
        }

        if (Str::startsWith($trimmed, ['http://', 'https://'])) {
            return $trimmed;
        }

        $normalized = ltrim($trimmed, '/');
        if (Str::startsWith($normalized, 'storage/')) {
            $normalized = substr($normalized, strlen('storage/'));
        }

        $diskName = $this->disk ?: 'public';
        $baseUrl = rtrim((string) config("filesystems.disks.{$diskName}.url", ''), '/');
        if ($baseUrl !== '') {
            return $baseUrl . '/' . $normalized;
        }

        return asset('storage/' . $normalized);
    }
}