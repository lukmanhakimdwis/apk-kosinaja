<?php

namespace Tests\Feature;

use App\Models\Pembayaran;
use App\Models\Tagihan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class KonfirmasiPembayaranTest extends KosinAjaScenarioTestCase
{
    public function test_tc_155_konfirmasi_pembayaran_penuh_menunggu_verifikasi(): void
    {
        $this->kirimPembayaran(800000);
    }

    public function test_tc_156_konfirmasi_cicilan_menunggu_verifikasi(): void
    {
        $this->kirimPembayaran(400000);
    }

    public function test_tc_157_nominal_kosong_ditolak(): void
    {
        $this->tolakValidasi(['nominal_pembayaran' => ''], 'nominal_pembayaran');
    }

    public function test_tc_158_tanpa_bukti_pembayaran_ditolak(): void
    {
        $this->tolakValidasi(['bukti_bayar' => null], 'bukti_bayar');
    }

    public function test_tc_159_nominal_nol_dan_negatif_ditolak(): void
    {
        foreach ([0, -10000] as $nominal) {
            $this->tolakValidasi(['nominal_pembayaran' => $nominal], 'nominal_pembayaran');
        }
    }

    public function test_tc_160_nominal_melebihi_sisa_tagihan_ditolak(): void
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);
        $this->actingAs($d['penghuni'])->from(route('penghuni.pembayaran.index'))
            ->post(route('penghuni.pembayaran.store'), $this->dataBayar($t, ['nominal_pembayaran' => 900000]))
            ->assertRedirect(route('penghuni.pembayaran.index'))->assertSessionHas('error', 'Nominal melebihi sisa tagihan.');
        $this->assertDatabaseCount('pembayarans', 0);
        $this->assertSaldo($t, 0.0, 800000.0, 'pending');
        $this->assertSame([], Storage::disk('public')->allFiles('bukti-bayar'));
    }

    public function test_tc_161_bukti_jpg_diterima(): void
    {
        $this->kirimPembayaran(400000, 'bukti.jpg');
    }

    public function test_tc_162_bukti_jpeg_diterima(): void
    {
        $this->kirimPembayaran(400000, 'bukti.jpeg');
    }

    public function test_tc_163_bukti_png_diterima(): void
    {
        $this->kirimPembayaran(400000, 'bukti.png');
    }

    public function test_tc_164_ukuran_tepat_10_mb_diterima(): void
    {
        $this->kirimPembayaran(400000, 'bukti.jpg', 10240);
    }

    public function test_tc_165_ukuran_11_mb_ditolak(): void
    {
        $this->tolakValidasi(['bukti_bayar' => UploadedFile::fake()->image('bukti.png')->size(11264)], 'bukti_bayar');
    }

    public function test_tc_167_pembayaran_diterima_memperbarui_sisa_tagihan_penghuni(): void
    {
        [$d, $t, $p] = $this->kirimPembayaran(400000);
        $this->actingAs($d['admin'])->post(route('admin.tagihan.validasi', $p))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('diterima', $p->fresh()->status_validasi);
        $this->assertSaldo($t, 400000.0, 400000.0, 'pending');
        $this->actingAs($d['penghuni'])->get(route('penghuni.pembayaran.index'))->assertOk()
            ->assertViewHas('tagihanAktif', fn ($rows) => $rows->first()?->sisa_tagihan === 400000.0)
            ->assertSee('400.000')->assertSee('Belum Lunas');
    }

    public function test_tc_168_pembayaran_ditolak_tidak_mengurangi_sisa_tagihan_penghuni(): void
    {
        [$d, $t, $p] = $this->kirimPembayaran(400000);
        $this->actingAs($d['admin'])->post(route('admin.tagihan.tolak', $p))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('ditolak', $p->fresh()->status_validasi);
        $this->assertSaldo($t, 0.0, 800000.0, 'pending');
        $this->actingAs($d['penghuni'])->get(route('penghuni.pembayaran.index'))->assertOk()
            ->assertViewHas('tagihanAktif', fn ($rows) => $rows->first()?->sisa_tagihan === 800000.0 && $rows->first()->status_label === 'ditolak')
            ->assertSee('800.000')->assertSee('Ditolak');
    }

    public function test_tc_169_penghuni_antrian_tidak_memiliki_tagihan_untuk_dibayar(): void
    {
        $kos = $this->kos();
        $d = $this->hunian($kos, 'antrian', 'Penghuni Antrian');
        $aktif = $this->hunian($kos, 'aktif', 'Penghuni Aktif');
        $tagihanLain = $this->tagihan($aktif);
        $this->actingAs($d['penghuni'])->get(route('penghuni.dashboard'))->assertRedirect(route('home'));
        // URL pembayaran saat ini masih dapat diakses, tetapi tidak memiliki tagihan.
        $this->get(route('penghuni.pembayaran.index'))->assertOk()
            ->assertViewHas('tagihanAktif', fn ($rows) => $rows->isEmpty())->assertSee('Belum Ada Tagihan');
        $this->post(route('penghuni.pembayaran.store'), $this->dataBayar($tagihanLain))
            ->assertForbidden();
        $this->assertDatabaseMissing('tagihans', ['id_user' => $d['penghuni']->id]);
        $this->assertDatabaseCount('pembayarans', 0);
    }

    private function kirimPembayaran(int $nominal, string $nama = 'bukti.jpg', int $ukuranKb = 100): array
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);
        $this->actingAs($d['penghuni'])->post(route('penghuni.pembayaran.store'),
            $this->dataBayar($t, [
                'nominal_pembayaran' => $nominal,
                'bukti_bayar' => UploadedFile::fake()->image($nama)->size($ukuranKb),
            ]))->assertRedirect(route('penghuni.pembayaran.index'))
            ->assertSessionHas('success')->assertSessionHasNoErrors();
        $p = Pembayaran::where('id_tagihan', $t->id_tagihan)->sole();
        $this->assertEquals($nominal, $p->nominal_pembayaran);
        $this->assertSame('menunggu', $p->status_validasi);
        Storage::disk('public')->assertExists($p->bukti_bayar);
        $this->assertSaldo($t, 0.0, 800000.0, 'pending');
        $this->assertSame('menunggu_verifikasi', $t->status_label);
        return [$d, $t, $p];
    }

    private function tolakValidasi(array $overrides, string $field): void
    {
        $d = $this->hunian($this->kos());
        $t = $this->tagihan($d);
        $this->actingAs($d['penghuni'])->from(route('penghuni.pembayaran.index'))
            ->post(route('penghuni.pembayaran.store'), $this->dataBayar($t, $overrides))
            ->assertRedirect(route('penghuni.pembayaran.index'))->assertSessionHasErrors($field);
        $this->assertDatabaseMissing('pembayarans', ['id_tagihan' => $t->id_tagihan]);
        $this->assertSaldo($t, 0.0, 800000.0, 'pending');
        $this->assertSame([], Storage::disk('public')->allFiles('bukti-bayar'));
    }
}
