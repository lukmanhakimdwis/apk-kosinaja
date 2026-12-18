<?php

namespace Tests\Feature;

use App\Models\Tagihan;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug07HargaKamarTest extends KosinAjaScenarioTestCase
{
    public function test_bug07_kenaikan_harga_tidak_mengubah_tagihan_lunas(): void
    {
        $kos = $this->kos();

        $kos['harga']->update(['harga' => 500000]);

        $d = $this->hunian($kos);

        $tagihan = $this->tagihan($d);

        $pembayaran = $this->pembayaran(
            $tagihan,
            500000,
            'diterima'
        );

        $tagihan->syncFinancialStatus();

        $this->assertSaldo(
            $tagihan,
            500000.0,
            0.0,
            'lunas'
        );

        // Admin menaikkan harga kamar.
        $this->actingAs($d['admin'])
            ->put(route('admin.kamar.harga.update', [
                'kamar' => $d['kamar'],
                'harga' => $d['harga'],
            ]), [
                'harga' => 600000,
                'id_periode' => $d['periode']->id_penagihan,
                'isactive' => 1,
            ])
            ->assertRedirect(
                route('admin.kamar.harga.index', $d['kamar'])
            )
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        // Harga lama tetap tersimpan dan dinonaktifkan.
        $this->assertDatabaseHas('harga_kamars', [
            'id_harga_kamar' => $d['harga']->id_harga_kamar,
            'harga' => 500000,
            'isactive' => false,
        ]);

        // Harga baru berhasil dibuat.
        $this->assertDatabaseHas('harga_kamars', [
            'id_kamar' => $d['kamar']->id_kamar,
            'harga' => 600000,
            'isactive' => true,
        ]);

        // Buka halaman pembayaran agar status disinkronkan.
        $this->actingAs($d['penghuni'])
            ->get(route('penghuni.pembayaran.index'))
            ->assertOk();

        $this->assertSame(
            500000.0,
            $tagihan->fresh()->total_tagihan
        );

        $this->assertSaldo(
            $tagihan,
            500000.0,
            0.0,
            'lunas'
        );

        $this->assertDatabaseHas('pembayarans', [
            'id_pembayaran' => $pembayaran->id_pembayaran,
            'nominal_pembayaran' => 500000,
            'status_validasi' => 'diterima',
        ]);
    }

    public function test_bug07_penurunan_harga_tidak_mengubah_sisa_cicilan_dan_tagihan_baru_memakai_harga_baru(): void
    {
        Notification::fake();

        $kos = $this->kos();

        $kos['harga']->update(['harga' => 500000]);

        $d = $this->hunian($kos);

        $tagihan = $this->tagihan($d);

        $this->pembayaran(
            $tagihan,
            200000,
            'diterima'
        );

        $tagihan->syncFinancialStatus();

        $this->assertSaldo(
            $tagihan,
            200000.0,
            300000.0,
            'pending'
        );

        // Admin menurunkan tarif menjadi Rp450.000.
        $this->actingAs($d['admin'])
            ->put(route('admin.kamar.harga.update', [
                'kamar' => $d['kamar'],
                'harga' => $d['harga'],
            ]), [
                'harga' => 450000,
                'id_periode' => $d['periode']->id_penagihan,
                'isactive' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Sisa cicilan lama tidak berubah.
        $this->assertSaldo(
            $tagihan,
            200000.0,
            300000.0,
            'pending'
        );

        $hargaBaru = $d['kamar']
            ->hargaKamars()
            ->where('isactive', true)
            ->sole();

        $this->assertEquals(
            450000,
            $hargaBaru->harga
        );

        // Buat pengajuan penghuni baru untuk periode berikutnya.
        $baru = $this->hunian(
            $kos,
            'menunggu',
            'Penghuni Baru'
        );

        $this->actingAs($d['admin'])
            ->put(
                route('admin.pengajuan.approve', $baru['hunian']),
                $this->dataHunian($baru, [
                    'id_harga_kamar' => $hargaBaru->id_harga_kamar,
                    'tanggal_masuk' => '2026-12-02',
                    'tanggal_keluar' => '2027-01-02',
                ])
            )
            ->assertRedirect(route('admin.pengajuan.index'))
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        $tagihanBaru = Tagihan::where(
            'id_user',
            $baru['penghuni']->id
        )->get();

        $this->assertNotEmpty($tagihanBaru);

        foreach ($tagihanBaru as $item) {
            $this->assertSame(
                450000.0,
                $item->total_tagihan
            );

            $this->assertEquals(
                $hargaBaru->id_harga_kamar,
                $item->id_harga_kamar
            );
        }

        // Tagihan lama tetap utuh.
        $this->assertSaldo(
            $tagihan,
            200000.0,
            300000.0,
            'pending'
        );
    }
}