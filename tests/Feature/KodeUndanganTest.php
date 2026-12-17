<?php

namespace Tests\Feature;

use App\Models\Kost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KodeUndanganTest extends TestCase
{
    use RefreshDatabase;

    private function buatKos(): Kost
    {
        $admin = User::create([
            'username' => 'undangan_' . uniqid(),
            'nik' => (string) random_int(1000000000000000, 9999999999999999),
            'nama' => 'Admin Pengujian',
            'password' => bcrypt('Password123'),
            'no_hp' => '081234567890',
            'role' => 'admin kost',
            'status' => 'aktif',
            'must_change_password' => false,
        ]);

        return Kost::create([
            'id_user' => $admin->id,
            'nama_kost' => 'Kos Pengujian ' . uniqid(),
            'alamat' => 'Banyuwangi',
            'deskripsi' => 'Kos pengujian kode undangan',
            'foto_kost' => [],
            'lokasi' => 'https://maps.google.com/',
        ]);
    }

    public function test_tc_202_kode_undangan_dibuat_otomatis(): void
    {
        $kost = $this->buatKos()->refresh();
        $this->assertNotEmpty($kost->kode_undangan);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $kost->kode_undangan);
        $this->assertDatabaseHas($kost->getTable(), [
            'id' => $kost->id,
            'kode_undangan' => $kost->kode_undangan,
        ]);
        $this->actingAs($kost->user)->get(route('admin.dashboard'))
            ->assertOk()->assertSee($kost->kode_undangan);
        $this->assertSame($kost->kode_undangan, $kost->fresh()->kode_undangan);
    }

    public function test_tc_203_admin_hanya_melihat_kode_kos_sendiri(): void
    {
        $kosA = $this->buatKos()->refresh();
        $kosB = $this->buatKos()->refresh();
        $this->assertNotEmpty($kosA->kode_undangan);
        $this->assertNotEmpty($kosB->kode_undangan);
        $this->assertNotSame($kosA->kode_undangan, $kosB->kode_undangan);

        $this->actingAs($kosA->user)->get(route('admin.dashboard'))
            ->assertOk()->assertSee($kosA->kode_undangan)
            ->assertDontSee($kosB->kode_undangan);

        $this->actingAs($kosB->user)->get(route('admin.dashboard'))
            ->assertOk()->assertSee($kosB->kode_undangan)
            ->assertDontSee($kosA->kode_undangan);
    }
}
