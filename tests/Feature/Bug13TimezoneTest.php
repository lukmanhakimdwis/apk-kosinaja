<?php

namespace Tests\Feature;

use App\Models\RiwayatHunian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug13TimezoneTest extends KosinAjaScenarioTestCase
{
    public function test_bug13_waktu_pengajuan_dikonversi_ke_wib(): void
    {
        Notification::fake();

        $d = $this->kos();

        $penghuni = $this->user(
            'penghuni kost',
            'Penghuni Uji Waktu'
        );

        // Waktu pengujian dalam UTC.
        $this->travelTo(
            Carbon::parse('2026-12-18 09:59:00', 'UTC')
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

        // Profil harus menampilkan waktu WIB.
        $this->get(route('penghuni.profil.index'))
            ->assertOk()
            ->assertSee('18 Des 2026, 16:59 WIB');

        $hunian = RiwayatHunian::where(
            'id_user',
            $penghuni->id
        )->sole();

        // Waktu asli di database tetap UTC.
        $this->assertSame(
            '2026-12-18 09:59:00',
            $hunian->getRawOriginal('created_at')
        );

        $this->travelBack();
    }

    public function test_bug13_konversi_wib_menangani_pergantian_tanggal(): void
    {
        Notification::fake();

        $d = $this->kos();

        $penghuni = $this->user(
            'penghuni kost',
            'Penghuni Uji Tengah Malam'
        );

        $this->travelTo(
            Carbon::parse('2026-12-18 18:00:00', 'UTC')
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

        // Waktu WIB sudah memasuki hari berikutnya.
        $this->get(route('penghuni.profil.index'))
            ->assertOk()
            ->assertSee('19 Des 2026, 01:00 WIB');

        // Muat ulang halaman.
        $this->get(route('penghuni.profil.index'))
            ->assertOk()
            ->assertSee('19 Des 2026, 01:00 WIB');

        $hunian = RiwayatHunian::where(
            'id_user',
            $penghuni->id
        )->sole();

        $this->assertSame(
            '2026-12-18 18:00:00',
            $hunian->getRawOriginal('created_at')
        );

        $this->travelBack();
    }
}