<?php

namespace Tests\Feature;

use Tests\Feature\Support\KosinAjaScenarioTestCase;

class KelolaAturanKosTest extends KosinAjaScenarioTestCase
{
    public function test_tc_145_admin_melihat_aturan_kos(): void
    {
        $d = $this->kos();
        $a = $this->aturan($d);
        $this->actingAs($d['admin'])->get(route('admin.aturan.index'))->assertOk()
            ->assertViewHas('aturans', fn ($rows) => $rows->modelKeys() === [$a->id])
            ->assertSee($a->isi);
    }

    public function test_tc_146_admin_melihat_aturan_kos_kosong(): void
    {
        $d = $this->kos();
        $this->actingAs($d['admin'])->get(route('admin.aturan.index'))->assertOk()
            ->assertViewHas('aturans', fn ($rows) => $rows->isEmpty())->assertSee('Belum Ada Aturan');
    }

    public function test_tc_147_admin_menambah_aturan_valid(): void
    {
        $d = $this->kos();
        $this->actingAs($d['admin'])->post(route('admin.aturan.store'), ['isi_aturan' => 'Jaga kebersihan.'])
            ->assertRedirect(route('admin.aturan.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('peraturans', ['kost_id' => $d['kost']->id, 'isi' => 'Jaga kebersihan.']);
        $this->get(route('admin.aturan.index'))->assertOk()->assertSee('Jaga kebersihan.');
    }

    public function test_tc_148_aturan_kosong_tidak_tersimpan(): void
    {
        $d = $this->kos();
        $this->actingAs($d['admin'])->post(route('admin.aturan.store'), ['isi_aturan' => ''])
            ->assertSessionHasErrors('isi_aturan');
        $this->assertDatabaseCount('peraturans', 0);
    }

    public function test_tc_149_admin_mengubah_aturan_valid(): void
    {
        $d = $this->kos();
        $a = $this->aturan($d);
        $this->actingAs($d['admin'])->put(route('admin.aturan.update', $a->id), ['isi_aturan' => 'Pintu ditutup pukul 22.00.'])
            ->assertRedirect(route('admin.aturan.index'))->assertSessionHas('success');
        $this->assertSame('Pintu ditutup pukul 22.00.', $a->fresh()->isi);
        $this->get(route('admin.aturan.index'))->assertOk()->assertSee('Pintu ditutup pukul 22.00.')->assertDontSee($a->isi);
    }

    public function test_tc_150_perubahan_aturan_kosong_ditolak(): void
    {
        $d = $this->kos();
        $a = $this->aturan($d);
        $this->actingAs($d['admin'])->put(route('admin.aturan.update', $a->id), ['isi_aturan' => ''])
            ->assertSessionHasErrors('isi_aturan');
        $this->assertSame($a->isi, $a->fresh()->isi);
    }

    public function test_tc_151_aturan_dihapus_setelah_konfirmasi(): void
    {
        $d = $this->kos();
        $a = $this->aturan($d);
        // Request DELETE adalah hasil konfirmasi Ya dari browser.
        $this->actingAs($d['admin'])->delete(route('admin.aturan.destroy', $a->id))
            ->assertRedirect(route('admin.aturan.index'))->assertSessionHas('success');
        $this->assertDatabaseMissing('peraturans', ['id' => $a->id]);
        $this->get(route('admin.aturan.index'))->assertOk()->assertDontSee($a->isi);
    }

    public function test_tc_154_perubahan_aturan_terlihat_penghuni_dan_publik(): void
    {
        $d = $this->hunian($this->kos());
        $this->actingAs($d['admin'])->post(route('admin.aturan.store'), ['isi_aturan' => 'Aturan awal pengujian.'])
            ->assertRedirect(route('admin.aturan.index'));
        $a = $d['kost']->aturanKos()->firstOrFail();
        $this->cekAturanPenghuniDanPublik($d, 'Aturan awal pengujian.');
        $this->actingAs($d['admin'])->put(route('admin.aturan.update', $a->id), ['isi_aturan' => 'Aturan baru pengujian.'])
            ->assertRedirect(route('admin.aturan.index'));
        $this->cekAturanPenghuniDanPublik($d, 'Aturan baru pengujian.', 'Aturan awal pengujian.');
        $this->actingAs($d['admin'])->delete(route('admin.aturan.destroy', $a->id))
            ->assertRedirect(route('admin.aturan.index'));
        $this->actingAs($d['penghuni'])->get(route('penghuni.aturan.index'))->assertOk()
            ->assertViewHas('aturans', fn ($rows) => $rows->isEmpty())->assertSee('Belum Ada Aturan')
            ->assertDontSee('Aturan baru pengujian.');
        auth()->guard()->logout();
        $this->get(route('detailKost', $d['kost']->id))->assertOk()->assertDontSee('Aturan baru pengujian.');
    }

    private function cekAturanPenghuniDanPublik(array $d, string $isi, ?string $lama = null): void
    {
        $r = $this->actingAs($d['penghuni'])->get(route('penghuni.aturan.index'))->assertOk()->assertSee($isi);
        if ($lama !== null) {
            $r->assertDontSee($lama);
        }
        auth()->guard()->logout();
        $r = $this->get(route('detailKost', $d['kost']->id))->assertOk()->assertSee($isi);
        if ($lama !== null) {
            $r->assertDontSee($lama);
        }
    }
}
