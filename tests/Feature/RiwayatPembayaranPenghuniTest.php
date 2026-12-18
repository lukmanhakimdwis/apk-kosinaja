<?php

namespace Tests\Feature;

use Tests\Feature\Support\KosinAjaScenarioTestCase;

class RiwayatPembayaranPenghuniTest extends KosinAjaScenarioTestCase
{
    public function test_tc_170_penghuni_melihat_riwayat_pembayaran_milik_sendiri(): void
    {
        $kos = $this->kos();
        $d = $this->hunian($kos, 'aktif', 'Penghuni Uji');
        $lain = $this->hunian($this->kos('Kos Lain'), 'aktif', 'Penghuni Lain');
        $p = $this->pembayaran($this->tagihan($d), 400000, 'diterima');
        $this->pembayaran($this->tagihan($lain), 123000, 'diterima');
        $this->actingAs($d['penghuni'])->get(route('penghuni.riwayat-pembayaran'))->assertOk()
            ->assertViewIs('penghuni.pembayaran.riwayat')
            ->assertViewHas('items', fn ($rows) => $rows->modelKeys() === [$p->id_pembayaran])
            ->assertSee('400.000')->assertSee('Diterima')->assertDontSee('123.000');
    }

    public function test_tc_171_detail_dan_preview_bukti_pembayaran_tersedia(): void
    {
        $d = $this->hunian($this->kos());
        $p = $this->pembayaran($this->tagihan($d), 400000, 'menunggu');
        // Detail ditampilkan dalam tabel dan preview gambar, tanpa rute detail tersendiri.
        $this->actingAs($d['penghuni'])->get(route('penghuni.riwayat-pembayaran'))->assertOk()
            ->assertViewHas('items', fn ($rows) => $rows->first()?->id_pembayaran === $p->id_pembayaran)
            ->assertSee('400.000')->assertSee('Menunggu')->assertSee('10 Oct 2026')
            ->assertSee($p->bukti_bayar)->assertSee('openImageModal(');
    }
}
