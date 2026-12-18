<?php

namespace Tests\Feature;

use Tests\Feature\Support\KosinAjaScenarioTestCase;

class VerifikasiPembayaranTest extends KosinAjaScenarioTestCase
{
    public function test_tc_122_pembayaran_penuh_diterima(): void
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);
        $p = $this->pembayaran($t, 800000);
        $this->actingAs($d['admin'])->post(route('admin.tagihan.validasi', $p))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('diterima', $p->fresh()->status_validasi);
        $this->assertSaldo($t, 800000.0, 0.0, 'lunas');
        $this->assertEquals($d['admin']->id, $t->validated_by);
    }

    public function test_tc_123_pembayaran_cicilan_diterima(): void
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);
        $p = $this->pembayaran($t, 300000);
        $this->actingAs($d['admin'])->post(route('admin.tagihan.validasi', $p))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('diterima', $p->fresh()->status_validasi);
        $this->assertSaldo($t, 300000.0, 500000.0, 'pending');
    }

    public function test_tc_124_pembayaran_ditolak_saldo_tetap(): void
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);
        $p = $this->pembayaran($t, 300000);
        $this->actingAs($d['admin'])->post(route('admin.tagihan.tolak', $p))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('ditolak', $p->fresh()->status_validasi);
        $this->assertSaldo($t, 0.0, 800000.0, 'pending');
        $this->assertSame('ditolak', $t->status_label);
    }
}
