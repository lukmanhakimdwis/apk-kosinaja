<?php

namespace Tests\Feature;

use Barryvdh\DomPDF\Facade\Pdf;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class RiwayatPembayaranAdminTest extends KosinAjaScenarioTestCase
{
    public function test_tc_125_melihat_riwayat_pembayaran_admin(): void
    {
        $d = $this->hunian($this->kos());
        $p = $this->pembayaran($this->tagihan($d), 400000, 'diterima');
        $this->actingAs($d['admin'])->get(route('admin.tagihan.riwayat'))
            ->assertOk()->assertViewIs('admin.tagihan.riwayat')
            ->assertViewHas('riwayat', fn ($rows) => $rows->modelKeys() === [$p->id_pembayaran])
            ->assertViewHas('bulanTahun', '2026-10')
            ->assertSee($d['penghuni']->nama)->assertSee('400.000');
    }

    public function test_tc_126_filter_periode_dengan_data(): void
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);
        $p = $this->pembayaran($t, 200000, 'diterima', '2026-09-10');
        $this->pembayaran($t, 300000, 'diterima', '2026-10-10');
        $this->pembayaran($t, 100000, 'diterima', '2025-09-10');
        $this->actingAs($d['admin'])->get(route('admin.tagihan.riwayat', ['bulan' => '2026-09']))
            ->assertOk()->assertViewHas('riwayat', fn ($rows) => $rows->modelKeys() === [$p->id_pembayaran])
            ->assertViewHas('totalNominalRiwayat', fn ($total) => (float) $total === 200000.0);
    }

    public function test_tc_127_filter_periode_tanpa_data(): void
    {
        $d = $this->hunian($this->kos());
        $this->pembayaran($this->tagihan($d), 400000, 'diterima');
        $this->actingAs($d['admin'])->get(route('admin.tagihan.riwayat', ['bulan' => '2026-08']))
            ->assertOk()->assertViewHas('riwayat', fn ($rows) => $rows->isEmpty())
            ->assertViewHas('totalNominalRiwayat', fn ($total) => (float) $total === 0.0)
            ->assertSee('Tidak ada pembayaran pada bulan ini.');
    }

    public function test_tc_128_total_hanya_pembayaran_diterima(): void
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);
        $a = $this->pembayaran($t, 200000, 'diterima');
        $b = $this->pembayaran($t, 300000, 'diterima');
        $this->pembayaran($t, 100000, 'menunggu');
        $this->pembayaran($t, 150000, 'ditolak');
        $r = $this->actingAs($d['admin'])->get(route('admin.tagihan.riwayat'))->assertOk();
        $this->assertEqualsCanonicalizing([$a->id_pembayaran, $b->id_pembayaran], $r->viewData('riwayat')->modelKeys());
        $this->assertEquals(500000, $r->viewData('totalNominalRiwayat'));
        $r->assertSee('500.000');
    }

    public function test_tc_129_riwayat_terisolasi_antar_kos(): void
    {
        $a = $this->hunian($this->kos('Kos A'), 'aktif', 'Penghuni Alfa');
        $b = $this->hunian($this->kos('Kos B'), 'aktif', 'Penghuni Beta');
        $pa = $this->pembayaran($this->tagihan($a), 200000, 'diterima');
        $pb = $this->pembayaran($this->tagihan($b), 300000, 'diterima');
        $this->actingAs($a['admin'])->get(route('admin.tagihan.riwayat'))->assertOk()
            ->assertViewHas('riwayat', fn ($rows) => $rows->modelKeys() === [$pa->id_pembayaran])
            ->assertSee('Penghuni Alfa')->assertDontSee('Penghuni Beta');
        $this->actingAs($b['admin'])->get(route('admin.tagihan.riwayat'))->assertOk()
            ->assertViewHas('riwayat', fn ($rows) => $rows->modelKeys() === [$pb->id_pembayaran])
            ->assertSee('Penghuni Beta')->assertDontSee('Penghuni Alfa');
    }

    public function test_tc_130_detail_tagihan_memuat_bukti_pembayaran(): void
    {
        // Pada aplikasi, detail bukti berada pada halaman Tagihan per penghuni.
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);
        $p = $this->pembayaran($t, 400000, 'diterima');
        $r = $this->actingAs($d['admin'])->get(route('admin.tagihan.detail', $d['penghuni']->id))
            ->assertOk()->assertViewIs('admin.tagihan.detail')->assertSee($d['penghuni']->nama)
            ->assertSee('400.000')->assertSee($p->bukti_bayar)
            ->assertSee('Diterima');
        $this->assertTrue($r->viewData('items')->first()->pembayaran->contains('id_pembayaran', $p->id_pembayaran));
    }

    public function test_tc_131_riwayat_tetap_memuat_pembayaran_tanpa_bukti(): void
    {
        // Skema bukti_bayar wajib string; data lama tanpa bukti direpresentasikan string kosong.
        $d = $this->hunian($this->kos());
        $p = $this->pembayaran($this->tagihan($d), 400000, 'diterima', '2026-10-10', '');
        $this->actingAs($d['admin'])->get(route('admin.tagihan.riwayat'))->assertOk()
            ->assertViewHas('riwayat', fn ($rows) => $rows->first()?->id_pembayaran === $p->id_pembayaran && $rows->first()->bukti_bayar === '')
            ->assertSee($d['penghuni']->nama)->assertSee('400.000');
    }

    public function test_tc_132_export_pdf_sesuai_periode(): void
    {
        $d = $this->hunian($this->kos(), 'aktif', 'Penghuni PDF');
        $t = $this->tagihan($d);
        $p = $this->pembayaran($t, 400000, 'diterima');
        $this->pembayaran($t, 100000, 'diterima', '2026-09-10');
        $this->pembayaran($t, 200000, 'menunggu');
        $lain = $this->hunian($this->kos('Kos Lain'), 'aktif', 'Penghuni Lain');
        $this->pembayaran($this->tagihan($lain), 500000, 'diterima');

        // Periksa data yang diteruskan ke PDF asli; generator tetap membuat berkas PDF.
        $generator = Pdf::getFacadeRoot();
        Pdf::shouldReceive('loadView')->once()->withArgs(function ($view, $data) use ($p) {
            $this->assertSame('admin.tagihan.pdf', $view);
            $this->assertSame([$p->id_pembayaran], $data['pembayaran']->modelKeys());
            $this->assertEquals(400000, $data['totalNominal']);
            $this->assertSame('2026-10', $data['bulanInput']);
            return true;
        })->andReturnUsing(fn ($view, $data) => $generator->loadView($view, $data));

        $response = $this->actingAs($d['admin'])->get(route('admin.tagihan.export-pdf', ['bulan' => '2026-10']));
        $response->assertOk()->assertDownload('laporan-pembayaran-2026-10.pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_tc_134_penghuni_ditolak_mengakses_riwayat_admin(): void
    {
        $d = $this->hunian($this->kos());
        $this->actingAs($d['penghuni'])->get(route('admin.tagihan.riwayat'))->assertForbidden();
    }
}
