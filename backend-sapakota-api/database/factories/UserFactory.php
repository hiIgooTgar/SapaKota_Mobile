<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Data default: warga aktif dengan profil lengkap.
     */
    public function definition(): array
    {
        return [
            'firebase_uid' => Str::random(28),
            'nama_lengkap' => fake('id_ID')->name(),
            'email'        => fake()->unique()->safeEmail(),
            'no_hp'        => fake()->numerify('08##########'),
            'kelurahan'    => fake()->randomElement([
                'Karangklesem', 'Purwokerto Kidul', 'Teluk', 'Bobosan', 'Sumampir',
            ]),
            'rt_rw'        => fake()->numerify('0#0#'),
            'role'         => 'warga',
            'status'       => 'aktif',
            'id_instansi'  => null,
        ];
    }

    /* ---------- State peran ---------- */

    public function warga(): static
    {
        return $this->state(fn () => [
            'role'        => 'warga',
            'id_instansi' => null,
        ]);
    }

    /**
     * Petugas wajib terhubung ke satu instansi.
     */
    public function petugas(?int $idInstansi = null): static
    {
        return $this->state(fn () => [
            'role'        => 'petugas',
            'id_instansi' => $idInstansi,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'role'        => 'admin',
            'id_instansi' => null,
        ]);
    }

    /* ---------- State kondisi akun ---------- */

    public function nonaktif(): static
    {
        return $this->state(fn () => [
            'status' => 'nonaktif',
        ]);
    }

    public function profilBelumLengkap(): static
    {
        return $this->state(fn () => [
            'no_hp'     => null,
            'kelurahan' => null,
            'rt_rw'     => null,
        ]);
    }
}