<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Bentuk data profil pengguna yang dikirim ke aplikasi Flutter.
     */
    public function toArray(Request $request): array
    {
        return [
            'id_user' => $this->id_user,
            'id_instansi' => $this->id_instansi,
            'instansi' => $this->whenLoaded('instansi'),
            'nama_lengkap' => $this->nama_lengkap,
            'email' => $this->email,
            'jenis_kelamin' => $this->jenis_kelamin,
            'no_hp' => $this->no_hp,
            'provinsi' => $this->provinsi,
            'kabupaten' => $this->kabupaten,
            'kecamatan' => $this->kecamatan,
            'kelurahan' => $this->kelurahan,
            'rt_rw' => $this->rt_rw,
            'alamat' => $this->alamat,
            'role' => $this->role,
            'status' => $this->status,
            'is_verified' => (int) $this->is_verified,
            'foto_profil' => $this->foto_profil,
            'foto_profil_url' => $this->resolveFotoProfilUrl(),
            'profil_lengkap' => $this->isProfileComplete(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
