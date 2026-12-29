<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profil_memerlukan_login(): void
    {
        $this->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_akun_nonaktif_ditolak(): void
    {
        Sanctum::actingAs(User::factory()->nonaktif()->create());

        $this->getJson('/api/profile')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'ACCOUNT_INACTIVE');
    }

    public function test_pengguna_dapat_melihat_profil(): void
    {
        $user = User::factory()->create(['rt_rw' => '0305']);
        Sanctum::actingAs($user);

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.id_user', $user->id_user)
            ->assertJsonPath('data.rt_rw', '0305')
            ->assertJsonPath('data.profil_lengkap', true)
            ->assertJsonMissingPath('data.password');
    }

    public function test_profil_menjadi_lengkap_setelah_diperbarui(): void
    {
        $user = User::factory()->profilBelumLengkap()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/profile')->assertJsonPath('data.profil_lengkap', false);

        $this->putJson('/api/profile', [
            'no_hp' => '081234567890',
            'kelurahan' => 'Grendeng',
            'rt_rw' => '0305',
        ])->assertOk()->assertJsonPath('data.profil_lengkap', true);

        $this->assertDatabaseHas('users', ['id_user' => $user->id_user, 'rt_rw' => '0305']);
    }

    public function test_role_status_dan_email_tidak_dapat_diubah(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'nama_lengkap' => 'Nama Baru',
            'role' => 'admin',
            'status' => 'nonaktif',
            'email' => 'lain@example.com',
        ])->assertOk();

        $this->assertDatabaseHas('users', [
            'id_user' => $user->id_user,
            'nama_lengkap' => 'Nama Baru',
            'role' => 'warga',
            'status' => 'aktif',
            'email' => $user->email,
        ]);
    }

    public function test_input_tidak_sah_ditolak(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/profile', [
            'nama_lengkap' => '',
            'no_hp' => '12345',
            'rt_rw' => '35',
        ])->assertUnprocessable()->assertJsonValidationErrors(['nama_lengkap', 'no_hp', 'rt_rw']);

        $this->putJson('/api/profile', [])->assertUnprocessable();
    }

    public function test_foto_lama_dihapus_saat_foto_baru_diunggah(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('foto_profil/lama.jpg', 'x');

        $user = User::factory()->create(['foto_profil' => 'foto_profil/lama.jpg']);
        Sanctum::actingAs($user);

        $this->post('/api/profile', [
            '_method' => 'PUT',
            'foto_profil' => UploadedFile::fake()->create('baru.jpg', 100, 'image/jpeg'),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertMissing('foto_profil/lama.jpg');
        Storage::disk('public')->assertExists($user->fresh()->foto_profil);
    }
}
