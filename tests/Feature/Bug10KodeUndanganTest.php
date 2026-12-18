<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Notification;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug10KodeUndanganTest extends KosinAjaScenarioTestCase
{
    public function test_bug10_kode_undangan_10_karakter_diterima(): void
    {
        Notification::fake();

        $d = $this->kos();

        $d['kost']->update([
            'kode_undangan' => 'KOSMAWAR01',
        ]);

        $penghuni = $this->user(
            'penghuni kost',
            'Penghuni Kode Lama'
        );

        $this->actingAs($penghuni)
            ->get(route('penghuni.profil.index'))
            ->assertOk()
            ->assertSee('id="kodeUnikInput"', false)
            ->assertSee('8 atau 10 karakter');

        $this->postJson(
            route('penghuni.hubungkan.kode'),
            ['kode_undangan' => 'KOSMAWAR01']
        )
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('riwayat_hunians', [
            'id_user' => $penghuni->id,
            'id_kost' => $d['kost']->id,
            'status' => 'menunggu',
        ]);

        $this->assertDatabaseCount('riwayat_hunians', 1);
    }

    public function test_bug10_kode_baru_8_karakter_tetap_berfungsi(): void
    {
        Notification::fake();

        $d = $this->kos();

        $this->actingAs($d['admin'])
            ->post(route('admin.kost.refresh-kode'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $kode = $d['kost']->fresh()->kode_undangan;

        $this->assertMatchesRegularExpression(
            '/^[A-Z0-9]{8}$/',
            $kode
        );

        $penghuni = $this->user(
            'penghuni kost',
            'Penghuni Kode Baru'
        );

        $this->actingAs($penghuni)
            ->postJson(
                route('penghuni.hubungkan.kode'),
                ['kode_undangan' => $kode]
            )
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('riwayat_hunians', [
            'id_user' => $penghuni->id,
            'id_kost' => $d['kost']->id,
            'status' => 'menunggu',
        ]);

        $this->assertDatabaseCount('riwayat_hunians', 1);
    }
}