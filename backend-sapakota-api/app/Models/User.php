<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Primary key tabel users bukan "id", melainkan "id_user".
     */
    protected $primaryKey = 'id_user';

    /**
     * Kolom yang boleh diisi massal (create/update/fill).
     * role, status, id_instansi, dan password SENGAJA tidak dimasukkan.
     */
    protected $fillable = [
        'firebase_uid',
        'nama_lengkap',
        'email',
        'no_hp',
        'kelurahan',
        'rt_rw',
        'foto_profil',
        'fcm_token',
    ];

    /**
     * Kolom yang tidak ikut saat model diubah menjadi JSON.
     */
    protected $hidden = [
        'password',
        'fcm_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    /* ---------- Relasi ---------- */

    /**
     * Instansi tempat petugas bekerja (null untuk warga/admin).
     */
    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class, 'id_instansi', 'id_instansi');
    }

    /**
     * Laporan yang dibuat user ini.
     */
    public function laporan(): HasMany
    {
        return $this->hasMany(Laporan::class, 'id_user', 'id_user');
    }

    /* ---------- Helper ---------- */

    /**
     * Profil dianggap lengkap jika data wajib sudah terisi.
     */
    public function isProfileComplete(): bool
    {
        return filled($this->nama_lengkap)
            && filled($this->no_hp)
            && filled($this->kelurahan)
            && filled($this->rt_rw);
    }

    /**
     * Cek apakah user memiliki salah satu peran yang diberikan.
     * Contoh: $user->hasRole('petugas', 'admin')
     */
    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isActive(): bool
    {
        return $this->status === 'aktif';
    }
}