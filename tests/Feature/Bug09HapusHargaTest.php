<?php

namespace Tests\Feature;

use App\Models\HargaKamar;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug09HapusHargaTest extends KosinAjaScenarioTestCase
{
    public function test_bug09_harga_yang_digunakan_tagihan_tidak_dapat_dihapus(): void
    {
        $d = $this->hunian($this->kos());

        $tagihan = $this->tagihan($d);

        $this->actingAs($d['admin'])
            ->delete(route('admin.kamar.harga.destroy', [
                'kamar' => $d['kamar'],
                'harga' => $d['harga'],
            ]))
            ->assertRedirect(
                route('admin.kamar.harga.index', $d['kamar'])
            )
            ->assertSessionHasErrors('harga');

        $this->assertDatabaseHas('harga_kamars', [
            'id_harga_kamar' => $d['harga']->id_harga_kamar,
            'harga' => 800000,
        ]);

        $this->assertDatabaseHas('tagihans', [
            'id_tagihan' => $tagihan->id_tagihan,
            'id_harga_kamar' => $d['harga']->id_harga_kamar,
        ]);

        $this->assertSame(
            800000.0,
            $tagihan->fresh()->total_tagihan
        );

        $this->get(
            route('admin.kamar.harga.index', $d['kamar'])
        )
            ->assertOk()
            ->assertSee(
                'Harga kamar tidak dapat dihapus karena masih digunakan oleh tagihan.'
            );
    }

    public function test_bug09_harga_tagihan_lunas_tetap_terlindungi(): void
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
            ->delete(route('admin.kamar.harga.destroy', [
                'kamar' => $d['kamar'],
                'harga' => $d['harga'],
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('harga');

        $this->assertDatabaseHas('harga_kamars', [
            'id_harga_kamar' => $d['harga']->id_harga_kamar,
        ]);

        $this->assertDatabaseHas('pembayarans', [
            'id_pembayaran' => $pembayaran->id_pembayaran,
            'status_validasi' => 'diterima',
        ]);

        $this->assertSaldo(
            $tagihan,
            800000.0,
            0.0,
            'lunas'
        );
    }

    public function test_bug09_harga_belum_digunakan_dapat_diubah_dan_dihapus(): void
    {
        $d = $this->hunian($this->kos());

        $tagihan = $this->tagihan($d);

        $hargaBaru = HargaKamar::create([
            'id_kamar' => $d['kamar']->id_kamar,
            'id_periode' => $d['periode']->id_penagihan,
            'harga' => 900000,
            'isactive' => false,
        ]);

        // Ubah harga yang belum digunakan.
        $this->actingAs($d['admin'])
            ->put(route('admin.kamar.harga.update', [
                'kamar' => $d['kamar'],
                'harga' => $hargaBaru,
            ]), [
                'harga' => 950000,
                'id_periode' => $d['periode']->id_penagihan,
                'isactive' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals(
            950000,
            $hargaBaru->fresh()->harga
        );

        // Hapus harga yang belum memiliki tagihan.
        $this->delete(route('admin.kamar.harga.destroy', [
            'kamar' => $d['kamar'],
            'harga' => $hargaBaru,
        ]))
            ->assertRedirect()
            ->assertSessionHas('success', 'Harga dihapus.');

        $this->assertDatabaseMissing('harga_kamars', [
            'id_harga_kamar' => $hargaBaru->id_harga_kamar,
        ]);

        // Harga pertama dan tagihannya tetap utuh.
        $this->assertDatabaseHas('harga_kamars', [
            'id_harga_kamar' => $d['harga']->id_harga_kamar,
            'harga' => 800000,
        ]);

        $this->assertDatabaseHas('tagihans', [
            'id_tagihan' => $tagihan->id_tagihan,
        ]);
    }
}