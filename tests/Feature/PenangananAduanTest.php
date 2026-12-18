<?php

namespace Tests\Feature;

use Tests\Feature\Support\KosinAjaScenarioTestCase;

class PenangananAduanTest extends KosinAjaScenarioTestCase
{
    public function test_tc_135_daftar_aduan_berisi_data(): void
{
    $d = $this->hunian($this->kos());
    $a = $this->aduan($d);

    $this->actingAs($d['admin'])
        ->get(route('admin.aduan.index'))
        ->assertOk()
        ->assertViewHas('aduan', function ($rows) use ($a) {
            return $rows->modelKeys() === [$a->id_aduan]
                && $rows->first()->isi_aduan === $a->isi_aduan
                && $rows->first()->status === 'baru';
        })
        ->assertSee($d['penghuni']->nama)
        ->assertSee('Baru');
}

    public function test_tc_136_daftar_aduan_kosong(): void
    {
        $d = $this->kos();
        $this->actingAs($d['admin'])->get(route('admin.aduan.index'))->assertOk()
            ->assertViewHas('aduan', fn ($rows) => $rows->isEmpty())->assertSee('Belum Ada Aduan');
    }

    public function test_tc_137_admin_melihat_detail_aduan(): void
    {
        $d = $this->hunian($this->kos());
        $a = $this->aduan($d, ['foto_aduan' => 'aduan/lampu.png']);
        $this->actingAs($d['admin'])->get(route('admin.aduan.show', $a->id_aduan))
            ->assertOk()->assertViewIs('admin.aduan.show')
            ->assertViewHas('aduan', fn ($row) => $row->id_aduan === $a->id_aduan)
            ->assertSee($d['penghuni']->nama)->assertSee($a->isi_aduan)->assertSee('aduan/lampu.png');
    }

    public function test_tc_138_kembali_ke_daftar_tanpa_mengubah_aduan(): void
    {
        $d = $this->hunian($this->kos());
        $a = $this->aduan($d);
        $awal = $a->fresh()->getRawOriginal();
        $this->actingAs($d['admin'])->get(route('admin.aduan.show', $a->id_aduan))
            ->assertOk()->assertSee(route('admin.aduan.index'))->assertSee('Kembali');
        $this->get(route('admin.aduan.index'))->assertOk()->assertViewIs('admin.aduan.index');
        $this->assertSame($awal, $a->fresh()->getRawOriginal());
    }

    public function test_tc_139_tanggapan_valid_tersimpan_dan_tampil_pada_penghuni(): void
    {
        $d = $this->hunian($this->kos());
        $a = $this->aduan($d);
        $isi = 'Lampu sudah diganti.';
        $this->actingAs($d['admin'])->put(route('admin.aduan.update', $a->id_aduan),
            ['tanggapan_admin' => $isi, 'status' => 'selesai'])
            ->assertRedirect(route('admin.aduan.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('aduan', ['id_aduan' => $a->id_aduan, 'tanggapan_admin' => $isi, 'status' => 'selesai']);
        $this->actingAs($d['penghuni'])->get(route('penghuni.aduan.index'))->assertOk()
            ->assertSee($isi)->assertSee('Selesai');
    }

    public function test_tc_140_tanggapan_kosong_ditolak(): void
    {
        $d = $this->hunian($this->kos());
        $a = $this->aduan($d);
        $this->actingAs($d['admin'])->put(route('admin.aduan.update', $a->id_aduan),
            ['tanggapan_admin' => '', 'status' => 'selesai'])->assertSessionHasErrors('tanggapan_admin');
        $this->assertDatabaseHas('aduan', ['id_aduan' => $a->id_aduan, 'tanggapan_admin' => null, 'status' => 'baru']);
    }

    public function test_tc_142_aduan_hanya_dari_kos_admin(): void
    {
        $a = $this->hunian($this->kos('Kos A'));
        $b = $this->hunian($this->kos('Kos B'));
        $aa = $this->aduan($a, ['isi_aduan' => 'Keluhan air mati kos A']);
        $ab = $this->aduan($b, ['isi_aduan' => 'Keluhan pintu rusak kos B']);
        $this->actingAs($a['admin'])->get(route('admin.aduan.index'))->assertOk()
            ->assertViewHas('aduan', fn ($rows) => $rows->modelKeys() === [$aa->id_aduan])
            ->assertDontSee($ab->isi_aduan);
        $this->get(route('admin.aduan.show', $ab->id_aduan))->assertNotFound();
        $this->actingAs($b['admin'])->get(route('admin.aduan.index'))->assertOk()
            ->assertViewHas('aduan', fn ($rows) => $rows->modelKeys() === [$ab->id_aduan])
            ->assertDontSee($aa->isi_aduan);
    }

    public function test_tc_143_penghuni_melihat_tanggapan_admin(): void
    {
        $d = $this->hunian($this->kos());
        $a = $this->aduan($d, ['tanggapan_admin' => 'Teknisi menuju lokasi.', 'status' => 'diproses']);
        $this->actingAs($d['penghuni'])->get(route('penghuni.aduan.index'))->assertOk()
            ->assertViewHas('aduans', fn ($rows) => $rows->modelKeys() === [$a->id_aduan])
            ->assertSee($a->tanggapan_admin)->assertSee('Diproses');
    }

    public function test_tc_144_penghuni_melihat_aduan_belum_ditanggapi(): void
    {
        $d = $this->hunian($this->kos());
        $a = $this->aduan($d);
        $this->actingAs($d['penghuni'])->get(route('penghuni.aduan.index'))->assertOk()
            ->assertViewHas('aduans', fn ($rows) => $rows->first()?->id_aduan === $a->id_aduan && $rows->first()->status === 'baru')
            ->assertSee($a->isi_aduan)->assertSee('Belum ada tanggapan');
    }
}
