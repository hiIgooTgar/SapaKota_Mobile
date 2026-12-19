<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class UserResource extends JsonResource
{
    /**
     * Bentuk data user yang dikirim ke aplikasi Flutter.
     */
    public function toArray(Request $request): array
    {
        return [
            'id_user'        => $this->id_user,
            'nama_lengkap'   => $this->nama_lengkap,
            'email'          => $this->email,
            'no_hp'          => $this->no_hp,
            'kelurahan'      => $this->kelurahan,
            'rt_rw'          => $this->rt_rw,
            'role'           => $this->role,
            'status'         => $this->status,
            'id_instansi'    => $this->id_instansi,
            'foto_profil'    => $this->foto_profil
                ? Storage::disk('public')->url($this->foto_profil)
                : null,
            'profil_lengkap' => $this->isProfileComplete(),
            'created_at'     => $this->created_at?->toIso8601String(),
        ];
    }
}