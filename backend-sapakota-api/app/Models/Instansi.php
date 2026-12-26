<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Instansi extends Model
{
    public $timestamps = true;
    protected $table = 'instansi';
    protected $primaryKey = 'id_instansi';

    protected $fillable = [
        'nama_instansi',
        'kode',
        'deskripsi',
        'kontak',
        'email',
        'alamat',
        'logo',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function isAktif(): bool
    {
        return $this->status === 'aktif';
    }

    public function resolveLogoUrl(): ?string
    {
        if (empty($this->logo)) {
            return null;
        }

        $path = trim((string) $this->logo);
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        $normalized = ltrim($path, '/');
        if (Str::startsWith($normalized, 'storage/')) {
            $normalized = substr($normalized, strlen('storage/'));
        }

        $baseUrl = rtrim((string) config('filesystems.disks.public.url', ''), '/');
        if ($baseUrl !== '') {
            return $baseUrl . '/' . $normalized;
        }

        return asset('storage/' . $normalized);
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
