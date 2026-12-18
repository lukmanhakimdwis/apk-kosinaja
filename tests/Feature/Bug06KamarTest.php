<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug06KamarTest extends KosinAjaScenarioTestCase
{
    public function test_bug06_kamar_terisi_dengan_transaksi_tidak_dapat_dihapus(): void
    {
        $d = $this->hunian($this->kos());

        $tagihan = $this->tagihan($d);

        $pembayaran = $this->pembayaran(
            $tagihan,
            800000,
            'diterima'
        );

        $tagihan->syncFinancialStatus();

        $this->actingAs($d['admin'])
            ->delete(route('admin.kamar.destroy', $d['kamar']))
            ->assertRedirect(route('admin.kamar.index'))
            ->assertSessionHasErrors('kamar');

        $this->assertDatabaseHas('kamar_kosts', [
            'id_kamar' => $d['kamar']->id_kamar,
        ]);

        $this->assertDatabaseHas('riwayat_hunians', [
            'id_riwayat_hunian' => $d['hunian']->id_riwayat_hunian,
            'id_kamar' => $d['kamar']->id_kamar,
            'status' => 'aktif',
        ]);

        $this->assertDatabaseHas('tagihans', [
            'id_tagihan' => $tagihan->id_tagihan,
            'status' => 'lunas',
        ]);

        $this->assertDatabaseHas('pembayarans', [
            'id_pembayaran' => $pembayaran->id_pembayaran,
            'nominal_pembayaran' => 800000,
            'status_validasi' => 'diterima',
        ]);

        $this->assertSaldo(
            $tagihan,
            800000.0,
            0.0,
            'lunas'
        );

        Storage::disk('public')
            ->assertExists($pembayaran->bukti_bayar);

        $this->get(route('admin.kamar.index'))
            ->assertOk()
            ->assertSee('Kamar tidak dapat dihapus karena memiliki riwayat hunian atau tagihan.');
    }

    public function test_bug06_kamar_dengan_riwayat_nonaktif_tidak_dapat_dihapus(): void
    {
        $d = $this->hunian($this->kos(), 'nonaktif');

        $this->actingAs($d['admin'])
            ->delete(route('admin.kamar.destroy', $d['kamar']))
            ->assertRedirect(route('admin.kamar.index'))
            ->assertSessionHasErrors('kamar');

        $this->assertDatabaseHas('kamar_kosts', [
            'id_kamar' => $d['kamar']->id_kamar,
        ]);

        $this->assertDatabaseHas('riwayat_hunians', [
            'id_riwayat_hunian' => $d['hunian']->id_riwayat_hunian,
            'id_kamar' => $d['kamar']->id_kamar,
            'status' => 'nonaktif',
        ]);
    }

    public function test_bug06_kamar_dengan_tagihan_tetap_terlindungi_meski_tanpa_hunian(): void
    {
        $d = $this->hunian($this->kos());

        $tagihan = $this->tagihan($d);

        // Simulasikan data lama tanpa relasi riwayat hunian.
        $d['hunian']->delete();

        $this->actingAs($d['admin'])
            ->delete(route('admin.kamar.destroy', $d['kamar']))
            ->assertRedirect(route('admin.kamar.index'))
            ->assertSessionHasErrors('kamar');

        $this->assertDatabaseHas('kamar_kosts', [
            'id_kamar' => $d['kamar']->id_kamar,
        ]);

        $this->assertDatabaseHas('tagihans', [
            'id_tagihan' => $tagihan->id_tagihan,
        ]);
    }

    public function test_bug06_kamar_kosong_tanpa_riwayat_dapat_dihapus(): void
    {
        $d = $this->kos();

        $this->actingAs($d['admin'])
            ->delete(route('admin.kamar.destroy', $d['kamar']))
            ->assertRedirect(route('admin.kamar.index'))
            ->assertSessionHas(
                'success',
                'Kamar berhasil dihapus.'
            );

        $this->assertDatabaseMissing('kamar_kosts', [
            'id_kamar' => $d['kamar']->id_kamar,
        ]);
    }
}