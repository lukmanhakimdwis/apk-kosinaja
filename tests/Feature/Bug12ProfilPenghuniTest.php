<?php

namespace Tests\Feature;

use App\Models\RiwayatHunian;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug12ProfilPenghuniTest extends KosinAjaScenarioTestCase
{
    public function test_bug12_identitas_kos_tampil_saat_menunggu_persetujuan(): void
    {
        Notification::fake();

        $d = $this->kos('Kos Mawar');

        $penghuni = $this->user(
            'penghuni kost',
            'Penghuni Uji Profil'
        );

        $this->actingAs($penghuni)
            ->postJson(
                route('penghuni.hubungkan.kode'),
                [
                    'kode_undangan' => $d['kost']->kode_undangan,
                ]
            )
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->get(route('penghuni.profil.index'))
            ->assertOk()
            ->assertSee('Nama Kost')
            ->assertSee('Kos Mawar')
            ->assertSee('Menunggu Approval');

        $this->assertDatabaseHas('riwayat_hunians', [
            'id_user' => $penghuni->id,
            'id_kost' => $d['kost']->id,
            'status' => 'menunggu',
        ]);
    }

    public function test_bug12_perubahan_kode_tidak_mengubah_tujuan_pengajuan(): void
    {
        Notification::fake();

        $d = $this->kos('Kos Mawar');

        $kodeLama = $d['kost']->kode_undangan;

        $penghuni = $this->user(
            'penghuni kost',
            'Penghuni Uji Refresh'
        );

        $this->actingAs($penghuni)
            ->postJson(
                route('penghuni.hubungkan.kode'),
                [
                    'kode_undangan' => $kodeLama,
                ]
            )
            ->assertOk()
            ->assertJson(['success' => true]);

        // Admin memperbarui kode undangan.
        $this->actingAs($d['admin'])
            ->post(route('admin.kost.refresh-kode'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $kodeBaru = $d['kost']->fresh()->kode_undangan;

        $this->assertNotSame($kodeLama, $kodeBaru);

        // Tujuan pengajuan tetap sama.
        $this->actingAs($penghuni)
            ->get(route('penghuni.profil.index'))
            ->assertOk()
            ->assertSee('Kos Mawar')
            ->assertSee('Menunggu Approval')
            ->assertDontSee($kodeBaru);

        $hunian = RiwayatHunian::where(
            'id_user',
            $penghuni->id
        )->sole();

        $this->assertEquals(
            $d['kost']->id,
            $hunian->id_kost
        );

        // Admin menyetujui pengajuan.
        $this->actingAs($d['admin'])
            ->put(
                route('admin.pengajuan.approve', $hunian),
                $this->dataHunian($d)
            )
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        // Profil penghuni menampilkan kos dan kamar aktif.
        $this->actingAs($penghuni)
            ->get(route('penghuni.profil.index'))
            ->assertOk()
            ->assertSee('Kos Mawar')
            ->assertSee('Nomor Kamar')
            ->assertSee($d['kamar']->nomor_kamar)
            ->assertSee('Disetujui');

        $this->assertDatabaseHas('riwayat_hunians', [
            'id_riwayat_hunian' => $hunian->id_riwayat_hunian,
            'id_kost' => $d['kost']->id,
            'id_kamar' => $d['kamar']->id_kamar,
            'status' => 'aktif',
        ]);
    }
}