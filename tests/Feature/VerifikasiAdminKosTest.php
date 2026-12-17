<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Kost;
use App\Notifications\AdminKostDisetujui;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VerifikasiAdminKosTest extends TestCase
{
    use RefreshDatabase;

    private function buatUser(string $role, string $status = 'aktif'): User
    {
        $user = User::create([
            'username' => 'verifikasi_' . uniqid(),
            'nik' => (string) random_int(1000000000000000, 9999999999999999),
            'nama' => 'Pengguna Pengujian',
            'password' => Hash::make('Password123'),
            'no_hp' => '081234567890',
            'role' => $role,
            'status' => $status,
            'must_change_password' => false,
        ]);

        if ($role === 'admin kost') {
            Kost::create([
                'id_user' => $user->id,
                'nama_kost' => 'Kos Pengujian Verifikasi',
                'alamat' => 'Banyuwangi',
                'deskripsi' => 'Data pengujian',
                'foto_kost' => [],
                'lokasi' => 'https://maps.google.com/',
            ]);
        }

        return $user;
    }

    public function test_tc_190_superadmin_menyetujui_pengajuan(): void
    {
        Notification::fake();
        $super = $this->buatUser('super admin');
        $admin = $this->buatUser('admin kost', 'pending');
        $lain = $this->buatUser('admin kost', 'pending');

        $this->actingAs($super)->post(route('superadmin.admin.validasi', $admin))
            ->assertRedirect(route('superadmin.pengajuan.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'status' => 'aktif']);
        $this->assertSame('pending', $lain->fresh()->status);
        Notification::assertSentTo($admin, AdminKostDisetujui::class);
    }

    public function test_tc_191_superadmin_menolak_pengajuan(): void
    {
        Notification::fake();
        $super = $this->buatUser('super admin');
        $admin = $this->buatUser('admin kost', 'pending');
        $lain = $this->buatUser('admin kost', 'pending');

        $this->actingAs($super)->post(route('superadmin.admin.tolak', $admin))
            ->assertRedirect(route('superadmin.pengajuan.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'status' => 'ditolak']);
        $this->assertSame('pending', $lain->fresh()->status);
        Notification::assertNotSentTo($admin, AdminKostDisetujui::class);
    }

    public function test_tc_192_admin_kos_tidak_boleh_memverifikasi(): void
    {
        Notification::fake();
        $admin = $this->buatUser('admin kost');
        $target = $this->buatUser('admin kost', 'pending');
        $this->actingAs($admin);

        $this->get(route('superadmin.pengajuan.index'))->assertForbidden();
        $this->post(route('superadmin.admin.validasi', $target))->assertForbidden();
        $this->post(route('superadmin.admin.tolak', $target))->assertForbidden();

        $this->assertSame('pending', $target->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_tc_193_id_pengajuan_tidak_tersedia(): void
    {
        Notification::fake();
        $super = $this->buatUser('super admin');
        $this->buatUser('admin kost', 'pending');
        $this->buatUser('admin kost', 'aktif');
        $idTidakAda = User::max('id') + 1;
        $sebelum = User::orderBy('id')->get()->map(fn (User $user) => $user->getAttributes())->all();
        $this->actingAs($super);

        $this->post(route('superadmin.admin.validasi', $idTidakAda))->assertNotFound();
        $this->post(route('superadmin.admin.tolak', $idTidakAda))->assertNotFound();

        $sesudah = User::orderBy('id')->get()->map(fn (User $user) => $user->getAttributes())->all();
        $this->assertSame($sebelum, $sesudah);
        Notification::assertNothingSent();
    }
}
