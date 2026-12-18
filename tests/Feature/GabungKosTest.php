<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Kost;
use App\Models\KamarKost;
use App\Models\RiwayatHunian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GabungKosTest extends TestCase
{
    use RefreshDatabase;

    private function buatUser(string $role): User
    {
        return User::create([
            'username' => 'gabung_' . uniqid(),
            'nik' => (string) random_int(1000000000000000, 9999999999999999),
            'nama' => 'Pengguna Pengujian',
            'password' => Hash::make('Password123'),
            'no_hp' => '081234567890',
            'role' => $role,
            'status' => 'aktif',
            'must_change_password' => false,
        ]);
    }

    private function buatKos(): Kost
    {
        return Kost::create([
            'nama_kost' => 'Kos Pengujian Gabung',
            'alamat' => 'Banyuwangi',
            'deskripsi' => 'Kos pengujian',
            'foto_kost' => [],
            'lokasi' => 'https://maps.google.com/',
            'id_user' => $this->buatUser('admin kost')->id,
        ]);
    }

    public function test_tc_194_kode_valid_membuat_pengajuan(): void
    {
        Notification::fake();
        $kost = $this->buatKos();
        $penghuni = $this->buatUser('penghuni kost');
        $this->actingAs($penghuni)->postJson(route('penghuni.hubungkan.kode'), [
            'kode_undangan' => $kost->kode_undangan,
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('riwayat_hunians', [
            'id_user' => $penghuni->id,
            'id_kost' => $kost->id,
            'id_kamar' => null,
            'status' => 'menunggu',
        ]);
        $this->assertSame(1, RiwayatHunian::where('id_user', $penghuni->id)->count());
    }

    public function test_tc_195_kode_salah_tidak_membuat_pengajuan(): void
    {
        $this->buatKos();
        $penghuni = $this->buatUser('penghuni kost');
        $this->actingAs($penghuni)->postJson(route('penghuni.hubungkan.kode'), [
            'kode_undangan' => 'KODE-TIDAK-TERDAFTAR',
        ])->assertOk()->assertJson(['success' => false, 'message' => 'Kode tidak ditemukan.']);
        $this->assertDatabaseMissing('riwayat_hunians', ['id_user' => $penghuni->id]);
    }

   public function test_tc_196_kode_kosong_ditolak(): void
{
    $this->buatKos();

    $penghuni = $this->buatUser('penghuni kost');

    $this->actingAs($penghuni);

    $skenario = [
        ['kode_undangan' => ''],
        ['kode_undangan' => '   '],
        [],
    ];

    foreach ($skenario as $payload) {

        $this->postJson(
            route('penghuni.hubungkan.kode'),
            $payload
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors('kode_undangan')
            ->assertJsonPath(
                'errors.kode_undangan.0',
                'Kode undangan wajib diisi.'
            );

        $this->assertDatabaseMissing('riwayat_hunians', [
            'id_user' => $penghuni->id,
        ]);
    }

    $this->assertDatabaseCount('riwayat_hunians', 0);
}

    public function test_tc_197_penghuni_aktif_tidak_dapat_bergabung_lagi(): void
    {
        $kost = $this->buatKos();
        $tujuan = $this->buatKos();
        $penghuni = $this->buatUser('penghuni kost');
        $kamar = KamarKost::create([
            'id_kost' => $kost->id,
            'nama_kamar' => 'Kamar Pengujian',
            'nomor_kamar' => '01',
            'ukuran_kamar' => '3x3 meter',
            'foto_kamar' => [],
        ]);
        $hunian = RiwayatHunian::create([
            'id_user' => $penghuni->id,
            'id_kost' => $kost->id,
            'id_kamar' => $kamar->id_kamar,
            'tanggal_masuk' => now()->subDays(7),
            'status' => 'aktif',
        ]);
        foreach ([$kost, $tujuan] as $target) {
            $this->actingAs($penghuni)->postJson(route('penghuni.hubungkan.kode'), [
                'kode_undangan' => $target->kode_undangan,
            ])->assertOk()->assertJson(['success' => false, 'message' => 'Kamu sudah punya pengajuan.']);
        }
        $this->assertSame(1, RiwayatHunian::where('id_user', $penghuni->id)->count());
        $this->assertDatabaseHas('riwayat_hunians', [
            'id_riwayat_hunian' => $hunian->id_riwayat_hunian,
            'id_user' => $penghuni->id,
            'id_kost' => $kost->id,
            'status' => 'aktif',
        ]);
    }
}
