<?php

namespace Tests\Feature;

use App\Models\Instansi;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Instansi $instansi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instansi = Instansi::create(['nama_instansi' => 'Dinas Uji', 'kode' => 'UJI', 'status' => 'aktif']);
        $this->admin = User::factory()->admin()->create(['nama_lengkap' => 'Admin Uji']);
        $this->withToken($this->admin->createToken('uji')->plainTextToken);
    }

    private function dataBaru(array $ubah = []): array
    {
        return [
            'nama_lengkap' => 'Budi Baru',
            'email' => 'Budi@Example.com',
            'password' => 'Rahasia123',
            'role' => 'warga',
            ...$ubah,
        ];
    }

    public function test_selain_admin_ditolak(): void
    {
        foreach ([User::factory()->create(), User::factory()->petugas($this->instansi->id_instansi)->create()] as $user) {
            $this->app['auth']->forgetGuards();
            $this->withToken($user->createToken('uji')->plainTextToken)
                ->getJson('/api/admin/users')
                ->assertForbidden();
        }
    }

    public function test_daftar_dapat_dicari_dan_difilter(): void
    {
        User::factory()->create(['nama_lengkap' => 'Siti Warga']);
        User::factory()->petugas($this->instansi->id_instansi)->create(['nama_lengkap' => 'Siti Petugas']);

        $this->getJson('/api/admin/users')->assertOk()->assertJsonPath('meta.total', 3);

        $this->getJson('/api/admin/users?search=siti&role=petugas')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.nama_lengkap', 'Siti Petugas')
            ->assertJsonPath('data.0.instansi.kode', 'UJI')
            ->assertJsonMissingPath('data.0.password');

        $this->getJson('/api/admin/users?role=bos')->assertUnprocessable();
    }

    public function test_user_buatan_admin_dapat_login(): void
    {
        $this->postJson('/api/admin/users', $this->dataBaru())
            ->assertCreated()
            ->assertJsonPath('data.email', 'budi@example.com')
            ->assertJsonPath('data.status', 'aktif');

        $this->postJson('/api/auth/login', ['email' => 'budi@example.com', 'password' => 'Rahasia123'])->assertOk();

        $this->postJson('/api/admin/users', $this->dataBaru())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_aturan_instansi_mengikuti_peran(): void
    {
        $this->postJson('/api/admin/users', $this->dataBaru(['role' => 'petugas']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_instansi');

        $id = $this->postJson('/api/admin/users', $this->dataBaru([
            'role' => 'petugas',
            'id_instansi' => $this->instansi->id_instansi,
        ]))->assertCreated()->json('data.id_user');

        $this->putJson("/api/admin/users/{$id}", ['id_instansi' => null])->assertUnprocessable();

        $this->putJson("/api/admin/users/{$id}", ['role' => 'warga'])
            ->assertOk()
            ->assertJsonPath('data.id_instansi', null);
    }

    public function test_sesi_dicabut_saat_akun_dinonaktifkan_atau_ganti_sandi(): void
    {
        $user = User::factory()->create();

        $user->createToken('hp');
        $this->putJson("/api/admin/users/{$user->id_user}", ['nama_lengkap' => 'Nama Lain'])->assertOk();
        $this->assertSame(1, $user->tokens()->count());

        $this->putJson("/api/admin/users/{$user->id_user}", ['status' => 'nonaktif'])->assertOk();
        $this->assertSame(0, $user->tokens()->count());

        $user->createToken('hp');
        $this->putJson("/api/admin/users/{$user->id_user}", ['password' => 'SandiBaru1'])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertTrue(Hash::check('SandiBaru1', $user->fresh()->password));
    }

    public function test_admin_tidak_dapat_mengunci_akun_sendiri(): void
    {
        $url = "/api/admin/users/{$this->admin->id_user}";

        $this->putJson($url, ['role' => 'warga'])->assertUnprocessable();
        $this->putJson($url, ['status' => 'nonaktif'])->assertUnprocessable();
        $this->deleteJson($url)->assertConflict();

        $this->admin->createToken('perangkat lain');
        $this->putJson($url, ['password' => 'SandiBaru1'])->assertOk();
        $this->assertSame(1, $this->admin->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->getJson($url)->assertOk();
    }

    public function test_hapus_user(): void
    {
        $user = User::factory()->create();

        $this->deleteJson("/api/admin/users/{$user->id_user}")->assertOk();
        $this->assertDatabaseMissing('users', ['id_user' => $user->id_user]);
        $this->deleteJson("/api/admin/users/{$user->id_user}")->assertNotFound();
        $this->getJson("/api/admin/users/{$user->id_user}")->assertNotFound();
    }

    public function test_user_yang_masih_terkait_data_lain_tidak_dapat_dihapus(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['warga1@sapakota.id', 'petugas.pu@sapakota.id', 'admin@sapakota.id'] as $email) {
            $id = User::where('email', $email)->value('id_user');
            $this->deleteJson("/api/admin/users/{$id}")->assertConflict();
            $this->assertDatabaseHas('users', ['id_user' => $id]);
        }

        $this->assertDatabaseCount('laporan', 6);
    }
}
