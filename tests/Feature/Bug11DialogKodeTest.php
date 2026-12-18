<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Notification;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug11DialogKodeTest extends KosinAjaScenarioTestCase
{
    public function test_bug11_dialog_debug_tidak_terdapat_pada_halaman_profil(): void
    {
        $penghuni = $this->user(
            'penghuni kost',
            'Penghuni Uji Dialog'
        );

        $this->actingAs($penghuni)
            ->get(route('penghuni.profil.index'))
            ->assertOk()
            ->assertDontSee("alert('TEST')", false)
            ->assertDontSee("console.log('MASUK FUNCTION')", false)
            ->assertSee('submitKodeUnik()', false);
    }

    public function test_bug11_kode_salah_dan_kode_valid_diproses_tanpa_duplikasi(): void
    {
        Notification::fake();

        $d = $this->kos();

        $d['kost']->update([
            'kode_undangan' => 'KOSUJI01',
        ]);

        $penghuni = $this->user(
            'penghuni kost',
            'Penghuni Uji Kode'
        );

        // Kirim kode yang salah.
        $this->actingAs($penghuni)
            ->postJson(
                route('penghuni.hubungkan.kode'),
                ['kode_undangan' => 'SALAH001']
            )
            ->assertOk()
            ->assertJson(['success' => false]);

        $this->assertDatabaseCount('riwayat_hunians', 0);

        // Kirim kode yang benar.
        $this->postJson(
            route('penghuni.hubungkan.kode'),
            ['kode_undangan' => 'KOSUJI01']
        )
            ->assertOk()
            ->assertJson(['success' => true]);

        // Coba kirim kembali.
        $this->postJson(
            route('penghuni.hubungkan.kode'),
            ['kode_undangan' => 'KOSUJI01']
        )
            ->assertOk()
            ->assertJson(['success' => false]);

        $this->assertDatabaseCount('riwayat_hunians', 1);

        $this->assertDatabaseHas('riwayat_hunians', [
            'id_user' => $penghuni->id,
            'id_kost' => $d['kost']->id,
            'status' => 'menunggu',
        ]);
    }
}