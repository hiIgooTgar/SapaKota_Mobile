<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */

    protected $table = 'users';
    protected $primaryKey = 'id_user';

    protected $fillable = [
        'firebase_uid',
        'id_instansi',
        'nama_lengkap',
        'email',
        'email_verified_at',
        'password',
        'jenis_kelamin',
        'provinsi',
        'kabupaten',
        'kecamatan',
        'kelurahan',
        'rt_rw',
        'alamat',
        'no_hp',
        'role',
        'status',
        'foto_profil',
        'is_verified',
        'fcm_token',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'email_verified_at' => 'datetime',
            'is_verified' => 'integer',
        ];
    }

    public function isEmailVerified(): bool
    {
        return (int) $this->is_verified === 1 || $this->email_verified_at !== null;
    }

    public function isAktif(): bool
    {
        return $this->status === 'aktif';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isPetugas(): bool
    {
        return $this->role === 'petugas';
    }

    public function isWarga(): bool
    {
        return $this->role === 'warga';
    }

    public function isProfileComplete(): bool
    {
        return filled($this->nama_lengkap)
            && filled($this->no_hp)
            && filled($this->kelurahan)
            && filled($this->rt_rw);
    }

    public function resolveFotoProfilUrl(): ?string
    {
        if (empty($this->foto_profil)) {
            return null;
        }

        if (Str::startsWith($this->foto_profil, ['http://', 'https://'])) {
            return $this->foto_profil;
        }

        return Storage::disk('public')->url($this->foto_profil);
    }

    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class, 'id_instansi', 'id_instansi');
    }

    public function laporan(): HasMany
    {
        return $this->hasMany(Laporan::class, 'id_user', 'id_user');
    }

    public function dukungan(): HasMany
    {
        return $this->hasMany(Dukungan::class, 'id_user', 'id_user');
    }

    public function notifikasi(): HasMany
    {
        return $this->hasMany(Notifikasi::class, 'id_user', 'id_user');
    }
}
