<?php

namespace Tests\Feature;

use App\Models\Kost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PencarianKosTest extends TestCase
{
    use RefreshDatabase;

    private int $urutan = 0;

    private function buatUser(string $role, string $status = 'aktif'): User
    {
        $nomor = ++$this->urutan;
        return User::create([
            'username' => 'pencarian_' . $nomor,
            'nik' => sprintf('350701%010d', $nomor),
            'nama' => 'Pengguna Pencarian ' . $nomor,
            'password' => bcrypt('Password123'),
            'no_hp' => '081234567890',
            'role' => $role,
            'status' => $status,
            'must_change_password' => false,
        ]);
    }

    private function buatKos(string $nama, string $alamat, string $status = 'aktif'): Kost
    {
        return Kost::create([
            'id_user' => $this->buatUser('admin kost', $status)->id,
            'nama_kost' => $nama,
            'alamat' => $alamat,
            'deskripsi' => 'Kos pengujian pencarian',
            'foto_kost' => [],
            'lokasi' => 'https://maps.google.com/',
        ]);
    }

    private function periksaHasil(string $kata, array $kosDiharapkan, array $kosDitolak = []): void
    {
        $response = $this->get(route('katalog', ['search' => $kata]));
        $response->assertOk()->assertViewIs('katalog.list');
        $ids = $response->viewData('kost')->getCollection()->pluck('id')->all();
        $this->assertEqualsCanonicalizing(array_map(fn ($kos) => $kos->id, $kosDiharapkan), $ids);
        foreach ($kosDiharapkan as $kos) {
            $response->assertSee($kos->nama_kost)->assertSee($kos->alamat);
        }
        foreach ($kosDitolak as $kos) {
            $response->assertDontSee($kos->nama_kost);
        }
    }

    public function test_tc_212_pencarian_nama_dan_alamat(): void
    {
        $a = $this->buatKos('Kos Melati', 'Jalan Kenanga');
        $b = $this->buatKos('Kos Mawar', 'Jalan Melati');
        $c = $this->buatKos('Kos Anggrek', 'Jalan Dahlia');
        $d = $this->buatKos('Kos Melati Pending', 'Jalan Melati', 'pending');
        $this->periksaHasil('Melati', [$a, $b], [$c, $d]);
        $this->periksaHasil('Kenanga', [$a], [$b, $c, $d]);
        $this->periksaHasil('Melati Kenanga', [$a], [$b, $c, $d]);
    }

    public function test_tc_213_pencarian_tidak_ditemukan(): void
    {
        $kos = $this->buatKos('Kos Melati', 'Jalan Kenanga');
        $response = $this->get(route('katalog', ['search' => 'ZzxTidakAda']));
        $response->assertOk()->assertSee('Kos tidak ditemukan')->assertDontSee($kos->nama_kost);
        $this->assertCount(0, $response->viewData('kost')->items());
    }

    public function test_tc_214_kata_kunci_kosong(): void
    {
        $a = $this->buatKos('Kos Melati', 'Jalan Kenanga');
        $b = $this->buatKos('Kos Mawar', 'Jalan Dahlia');
        $c = $this->buatKos('Kos Pending', 'Jalan Anggrek', 'pending');
        $this->periksaHasil('', [$a, $b], [$c]);
        $response = $this->get(route('katalog'));
        $response->assertOk();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $response->viewData('kost')->getCollection()->pluck('id')->all());
    }

    public function test_tc_215_hasil_pencarian_konsisten_antar_role(): void
    {
        $a = $this->buatKos('Kos Melati', 'Jalan Kenanga');
        $b = $this->buatKos('Kos Mawar', 'Jalan Dahlia');
        $this->periksaHasil('Melati', [$a], [$b]);
        foreach (['penghuni kost', 'admin kost', 'super admin'] as $role) {
            $this->actingAs($this->buatUser($role));
            $this->periksaHasil('Melati', [$a], [$b]);
        }
    }
}
