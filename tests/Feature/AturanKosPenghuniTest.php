<?php

namespace Tests\Feature;

use App\Models\AturanKos;
use App\Models\Kost;
use App\Models\KamarKost;
use App\Models\RiwayatHunian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AturanKosPenghuniTest extends TestCase
{
    use RefreshDatabase;

    private function buatUser(string $role): User
    {
        return User::create([
            'username' => 'aturan_' . uniqid(),
            'nik' => (string) random_int(1000000000000000, 9999999999999999),
            'nama' => 'Pengguna Pengujian Aturan',
            'password' => bcrypt('Password123'),
            'no_hp' => '081234567890',
            'role' => $role,
            'status' => 'aktif',
            'must_change_password' => false,
        ]);
    }

    private function buatKos(): Kost
    {
        return Kost::create([
            'id_user' => $this->buatUser('admin kost')->id,
            'nama_kost' => 'Kos Pengujian ' . uniqid(),
            'alamat' => 'Jl. Raya Banyuwangi',
            'deskripsi' => 'Kos pengujian aturan',
            'foto_kost' => [],
            'lokasi' => 'https://maps.google.com/',
        ]);
    }

    private function buatPenghuni(Kost $kost): User
    {
        $penghuni = $this->buatUser('penghuni kost');
        $kamar = KamarKost::create([
            'id_kost' => $kost->id,
            'nama_kamar' => 'Kamar A',
            'nomor_kamar' => '01',
            'ukuran_kamar' => '3x3 meter',
            'foto_kamar' => [],
        ]);
        RiwayatHunian::create([
            'id_user' => $penghuni->id,
            'id_kost' => $kost->id,
            'id_kamar' => $kamar->id_kamar,
            'tanggal_masuk' => now()->subDays(7)->toDateString(),
            'tanggal_keluar' => null,
            'status' => 'aktif',
        ]);
        return $penghuni;
    }

    private function buatAturan(Kost $kost, string $isi): AturanKos
    {
        return AturanKos::create([
            'kost_id' => $kost->id,
            'judul' => 'Aturan Kos',
            'isi' => $isi,
        ]);
    }

    private function periksaBacaSaja($response, AturanKos $aturan): void
    {
        foreach (['create', 'store', 'edit', 'update', 'destroy'] as $aksi) {
            $parameter = in_array($aksi, ['edit', 'update', 'destroy']) ? [$aturan->id] : [];
            $response->assertDontSee(route('admin.aturan.' . $aksi, $parameter), false);
        }
    }

    public function test_tc_183_penghuni_melihat_aturan_kos(): void
    {
        $kost = $this->buatKos();
        $penghuni = $this->buatPenghuni($kost);
        $aturan = $this->buatAturan($kost, 'Dilarang berisik berlebihan');
        $response = $this->actingAs($penghuni)->get(route('penghuni.aturan.index'));
        $response->assertOk()->assertViewIs('penghuni.aturan.aturan')
            ->assertSee($aturan->isi)->assertViewHas('aturans', fn ($data) => $data->count() === 1 && $data->first()->id === $aturan->id);
        $this->periksaBacaSaja($response, $aturan);
    }

    public function test_tc_184_penghuni_melihat_aturan_kos_kosong(): void
    {
        $kost = $this->buatKos();
        $this->actingAs($this->buatPenghuni($kost))->get(route('penghuni.aturan.index'))
            ->assertOk()->assertSee('Belum Ada Aturan')
            ->assertSee('Belum ada aturan kos yang ditambahkan.')
            ->assertViewHas('aturans', fn ($data) => $data->isEmpty());
    }

    public function test_tc_185_pencari_kos_melihat_aturan_pada_detail(): void
    {
        $kost = $this->buatKos();
        $aturan = $this->buatAturan($kost, 'Dilarang berisik berlebihan');
        $response = $this->get(route('detailKost', $kost->id));
        $response->assertOk()->assertSee($kost->nama_kost)->assertSee($aturan->isi);
        $this->periksaBacaSaja($response, $aturan);
    }

    // TC-186: Bagian aturan tidak ditampilkan jika kos belum memiliki aturan.
    public function test_tc_186_pencari_kos_melihat_detail_tanpa_aturan(): void
    {
        $kost = $this->buatKos();
        $this->assertTrue($kost->aturanKos()->get()->isEmpty());
        $this->get(route('detailKost', $kost->id))->assertOk()
            ->assertSee($kost->nama_kost)
            ->assertDontSee('<div class="section-title">Aturan Kost</div>', false)
            ->assertDontSee('Harap diperhatikan sebelum menyewa');
    }

    public function test_tc_187_aturan_kos_bersifat_baca_saja(): void
    {
        $kost = $this->buatKos();
        $aturan = $this->buatAturan($kost, 'Jaga kebersihan');
        $payload = ['isi_aturan' => 'Perubahan tanpa izin'];
        $this->post(route('admin.aturan.store'), $payload)->assertRedirect(route('login'));
        $this->put(route('admin.aturan.update', $aturan->id), $payload)->assertRedirect(route('login'));
        $this->delete(route('admin.aturan.destroy', $aturan->id))->assertRedirect(route('login'));
        $this->actingAs($this->buatPenghuni($kost));
        $this->get(route('admin.aturan.create'))->assertForbidden();
        $this->get(route('admin.aturan.edit', $aturan->id))->assertForbidden();
        $this->post(route('admin.aturan.store'), $payload)->assertForbidden();
        $this->put(route('admin.aturan.update', $aturan->id), $payload)->assertForbidden();
        $this->delete(route('admin.aturan.destroy', $aturan->id))->assertForbidden();
        $this->assertDatabaseCount('peraturans', 1);
        $this->assertDatabaseHas('peraturans', ['id' => $aturan->id, 'isi' => 'Jaga kebersihan']);
    }

    public function test_tc_188_penghuni_hanya_melihat_aturan_kos_sendiri(): void
    {
        $kost = $this->buatKos();
        $aturan = $this->buatAturan($kost, 'Aturan khusus kos pertama');
        $lain = $this->buatAturan($this->buatKos(), 'Aturan khusus kos kedua');
        $this->actingAs($this->buatPenghuni($kost))->get(route('penghuni.aturan.index'))
            ->assertOk()->assertSee($aturan->isi)->assertDontSee($lain->isi)
            ->assertViewHas('aturans', fn ($data) => $data->count() === 1 && $data->first()->id === $aturan->id);
    }
}
