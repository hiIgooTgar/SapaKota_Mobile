<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class LampiranLaporan extends Model
{
    public $timestamps = false;
    protected $table = 'lampiran_laporan';
    protected $primaryKey = 'id_lampiran';

    protected $fillable = [
        'id_laporan',
        'disk',
        'nama_file',
        'path_file',
        'thumbnail',
        'mime_type',
        'jenis_file',
        'ukuran_file',
        'durasi_detik',
        'urutan',
        'created_at',
    ];

    protected $appends = [
        'url_file',
        'url_thumbnail',
    ];

    protected function casts(): array
    {
        return [
            'ukuran_file' => 'integer',
            'durasi_detik' => 'integer',
            'urutan' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(Laporan::class, 'id_laporan', 'id_laporan');
    }

    public function getUrlFileAttribute(): ?string
    {
        return $this->resolveFileUrl();
    }

    public function getUrlThumbnailAttribute(): ?string
    {
        return $this->resolveThumbnailUrl();
    }

    public function resolveFileUrl(): ?string
    {
        return $this->resolveStorageUrl($this->path_file);
    }

    public function resolveThumbnailUrl(): ?string
    {
        return $this->resolveStorageUrl($this->thumbnail);
    }

    private function resolveStorageUrl(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $trimmed = trim($path);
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