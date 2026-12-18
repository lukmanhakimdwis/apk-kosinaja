<?php

namespace Tests\Feature;

use App\Models\Tagihan;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class StatusHunianTest extends KosinAjaScenarioTestCase
{
    public function test_tc_116_jatuh_tempo_nol_ditolak(): void
    {
        $d = $this->hunian($this->kos(), 'menunggu');
        $this->actingAs($d['admin'])->put(route('admin.pengajuan.approve', $d['hunian']),
            $this->dataHunian($d, ['jatuh_tempo_hari' => 0]))
            ->assertSessionHasErrors('jatuh_tempo_hari');
        $this->assertSame('menunggu', $d['hunian']->fresh()->status);
        $this->assertDatabaseCount('tagihans', 0);
    }

    public function test_tc_117_jatuh_tempo_delapan_hari_diterima(): void
    {
        $d = $this->hunian($this->kos(), 'menunggu');
        $this->actingAs($d['admin'])->put(route('admin.pengajuan.approve', $d['hunian']),
            $this->dataHunian($d))->assertRedirect(route('admin.pengajuan.index'))
            ->assertSessionHas('success')->assertSessionHasNoErrors();
        $this->assertSame('aktif', $d['hunian']->fresh()->status);
        $tagihan = Tagihan::where('id_user', $d['penghuni']->id)->orderBy('tanggal_mulai')->get();
        $this->assertCount(2, $tagihan);
        foreach ($tagihan as $t) {
            $this->assertSame($t->tanggal_mulai->copy()->addDays(8)->toDateString(), $t->tanggal_jatuh_tempo->toDateString());
        }
    }

    public function test_tc_118_periode_hunian_bentrok_ditolak(): void
    {
        $kos = $this->kos();
        $lama = $this->hunian($kos, 'aktif', 'Penghuni Lama');
        $baru = $this->hunian($kos, 'menunggu', 'Penghuni Baru');
        $this->actingAs($kos['admin'])->put(route('admin.pengajuan.approve', $baru['hunian']),
            $this->dataHunian($baru))->assertRedirect()->assertSessionHas('error');
        $this->assertSame('menunggu', $baru['hunian']->fresh()->status);
        $this->assertSame('aktif', $lama['hunian']->fresh()->status);
        $this->assertDatabaseCount('tagihans', 0);
    }

    public function test_tc_119_penghuni_nonaktif_tidak_memiliki_akses_dashboard_aktif(): void
    {
        $d = $this->hunian($this->kos());
        $d['hunian']->update(['tanggal_keluar' => '2026-10-09']);
        $tagihan = $this->tagihan($d);
        $this->actingAs($d['admin'])->put(route('admin.penghuni.nonaktifkan', $d['hunian']))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('nonaktif', $d['hunian']->fresh()->status);
        $this->assertDatabaseMissing('tagihans', ['id_tagihan' => $tagihan->id_tagihan]);
        $this->actingAs($d['penghuni'])->get(route('penghuni.dashboard'))->assertRedirect(route('home'));
    }

    public function test_tc_120_penghuni_antrian_diaktifkan(): void
    {
        $this->assertAktivasi('antrian');
    }

    public function test_tc_121_penghuni_nonaktif_diaktifkan_kembali(): void
    {
        $this->assertAktivasi('nonaktif');
    }

    private function assertAktivasi(string $status): void
    {
        $d = $this->hunian($this->kos(), $status);
        $akhir = $status === 'nonaktif' ? '2027-04-10' : '2026-12-10';
        $jumlahPeriode = $status === 'nonaktif' ? 6 : 2;
        if ($status === 'nonaktif') {
            $d['harga']->update(['harga' => 750000]);
        }
        $this->actingAs($d['admin'])->get(route('admin.penghuni.formAktifkan', $d['hunian']))
            ->assertOk()->assertViewIs('admin.penghuni.aktifkan');
        $this->put(route('admin.penghuni.aktifkan', $d['hunian']),
            $this->dataHunian($d, ['jatuh_tempo_hari' => 5, 'tanggal_keluar' => $akhir]))
            ->assertRedirect(route('admin.penghuni.aktif'))
            ->assertSessionHas('success')->assertSessionHasNoErrors();
        $hunian = $d['hunian']->fresh();
        $this->assertSame('aktif', $hunian->status);
        $this->assertEquals($d['kamar']->id_kamar, $hunian->id_kamar);
        $this->assertSame('2026-10-10', $hunian->tanggal_masuk->toDateString());
        $this->assertSame($akhir, $hunian->tanggal_keluar->toDateString());
        $tagihan = Tagihan::where('id_user', $d['penghuni']->id)->orderBy('tanggal_mulai')->get();
        $this->assertCount($jumlahPeriode, $tagihan);
        foreach ($tagihan as $t) {
            $this->assertSame($t->tanggal_mulai->copy()->addDays(5)->toDateString(), $t->tanggal_jatuh_tempo->toDateString());
            $this->assertEquals($d['harga']->id_harga_kamar, $t->id_harga_kamar);
            $this->assertEquals($d['harga']->harga, $t->total_tagihan);
            $this->assertSame('pending', $t->status);
        }
    }
}
