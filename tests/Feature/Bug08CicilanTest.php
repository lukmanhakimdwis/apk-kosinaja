<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Notification;
use App\Models\Pembayaran;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug08CicilanTest extends KosinAjaScenarioTestCase
{
    public function test_bug08_sisa_cicilan_500_dapat_dilunasi(): void
    {
        Notification::fake();

        $kos = $this->kos();
        $kos['harga']->update(['harga' => 500000]);

        $d = $this->hunian($kos);
        $t = $this->tagihan($d);

        // Kirim cicilan Rp499.500.
        $this->actingAs($d['penghuni'])
            ->post(
                route('penghuni.pembayaran.store'),
                $this->dataBayar($t, [
                    'nominal_pembayaran' => 499500,
                ])
            )
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        $p = Pembayaran::where(
            'id_tagihan',
            $t->id_tagihan
        )->sole();

        // Admin menerima cicilan.
        $this->actingAs($d['admin'])
            ->post(route('admin.tagihan.validasi', $p))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSaldo($t, 499500.0, 500.0, 'pending');

        // Penghuni melunasi sisa Rp500.
        $this->actingAs($d['penghuni'])
            ->post(
                route('penghuni.pembayaran.store'),
                $this->dataBayar($t, [
                    'nominal_pembayaran' => 500,
                ])
            )
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        $pelunasan = Pembayaran::where(
            'id_tagihan',
            $t->id_tagihan
        )->where('status_validasi', 'menunggu')->sole();

        $this->actingAs($d['admin'])
            ->post(route('admin.tagihan.validasi', $pelunasan))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSaldo($t, 500000.0, 0.0, 'lunas');

        $this->assertDatabaseCount('pembayarans', 2);
    }

    public function test_bug08_batas_sisa_tagihan_dapat_dilunasi(): void
    {
        Notification::fake();

        foreach ([1, 999, 1000] as $sisa) {
            $d = $this->hunian($this->kos());
            $t = $this->tagihan($d);

            $this->pembayaran(
                $t,
                800000 - $sisa,
                'diterima'
            );

            $this->actingAs($d['penghuni'])
                ->post(
                    route('penghuni.pembayaran.store'),
                    $this->dataBayar($t, [
                        'nominal_pembayaran' => $sisa,
                    ])
                )
                ->assertRedirect()
                ->assertSessionHas('success')
                ->assertSessionHasNoErrors();

            $p = Pembayaran::where(
                'id_tagihan',
                $t->id_tagihan
            )->where('status_validasi', 'menunggu')->sole();

            $this->actingAs($d['admin'])
                ->post(route('admin.tagihan.validasi', $p))
                ->assertRedirect()
                ->assertSessionHas('success');

            $this->assertSaldo($t, 800000.0, 0.0, 'lunas');
        }
    }

    public function test_bug08_cicilan_di_bawah_minimum_tetap_ditolak(): void
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);

        $this->actingAs($d['penghuni'])
            ->post(
                route('penghuni.pembayaran.store'),
                $this->dataBayar($t, [
                    'nominal_pembayaran' => 999,
                ])
            )
            ->assertSessionHasErrors('nominal_pembayaran');

        $this->assertDatabaseCount('pembayarans', 0);

        $this->assertSaldo($t, 0.0, 800000.0, 'pending');
    }

    public function test_bug08_pembayaran_melebihi_sisa_tetap_ditolak(): void
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);

        $this->pembayaran($t, 799000, 'diterima');

        $this->actingAs($d['penghuni'])
            ->post(
                route('penghuni.pembayaran.store'),
                $this->dataBayar($t, [
                    'nominal_pembayaran' => 1001,
                ])
            )
            ->assertSessionHasErrors('nominal_pembayaran');

        $this->assertDatabaseCount('pembayarans', 1);

        $this->assertSaldo($t, 799000.0, 1000.0, 'pending');
    }
}