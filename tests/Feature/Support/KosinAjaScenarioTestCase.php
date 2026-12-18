<?php

namespace Tests\Feature\Support;

use App\Models\Aduan;
use App\Models\AturanKos;
use App\Models\HargaKamar;
use App\Models\KamarKost;
use App\Models\Kost;
use App\Models\Pembayaran;
use App\Models\PeriodePenagihan;
use App\Models\RiwayatHunian;
use App\Models\Tagihan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class KosinAjaScenarioTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-10 10:00:00'));
        Storage::fake('public');
    }

    protected function user(string $role, string $nama): User
    {
        return User::create([
            'nama' => $nama,
            'username' => 'uji_' . bin2hex(random_bytes(6)),
            'nik' => (string) random_int(1000000000000000, 9999999999999999),
            'no_hp' => '081234567890',
            'password' => 'Password123',
            'role' => $role,
            'status' => 'aktif',
            'must_change_password' => false,
        ]);
    }

    protected function kos(string $nama = 'Kos Uji'): array
    {
        $admin = $this->user('admin kost', 'Admin ' . $nama);
        $kost = Kost::create([
            'nama_kost' => $nama,
            'alamat' => 'Jl. Pengujian Banyuwangi',
            'deskripsi' => 'Data pengujian',
            'lokasi' => 'https://maps.google.com/',
            'id_user' => $admin->id,
            'foto_kost' => [],
        ]);
        $kamar = KamarKost::create([
            'id_kost' => $kost->id,
            'nama_kamar' => 'Kamar Uji',
            'nomor_kamar' => 'A01',
            'ukuran_kamar' => '3x3 meter',
            'foto_kamar' => [],
        ]);
        $periode = PeriodePenagihan::firstOrCreate(
            ['periode_penagihan' => 'Bulanan'],
            ['jumlah_interval' => 1, 'satuan_interval' => 'bulan']
        );
        $harga = HargaKamar::create([
            'id_kamar' => $kamar->id_kamar,
            'id_periode' => $periode->id_penagihan,
            'harga' => 800000,
            'isactive' => true,
        ]);
        return compact('admin', 'kost', 'kamar', 'harga', 'periode');
    }

    protected function hunian(array $kos, string $status = 'aktif', string $nama = 'Penghuni Uji'): array
    {
        $penghuni = $this->user('penghuni kost', $nama);
        $hunian = RiwayatHunian::create([
            'id_user' => $penghuni->id,
            'id_kost' => $kos['kost']->id,
            'id_kamar' => $status === 'menunggu' ? null : $kos['kamar']->id_kamar,
            'tanggal_masuk' => '2026-10-01',
            'tanggal_keluar' => $status === 'menunggu' ? null : '2026-12-01',
            'status' => $status,
        ]);
        return $kos + compact('penghuni', 'hunian');
    }

    protected function tagihan(array $data): Tagihan
    {
        return Tagihan::create([
            'id_user' => $data['penghuni']->id,
            'id_kamar' => $data['kamar']->id_kamar,
            'id_harga_kamar' => $data['harga']->id_harga_kamar,
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-10-31',
            'tanggal_jatuh_tempo' => '2026-10-20',
            'status' => 'pending',
        ]);
    }

    protected function pembayaran(Tagihan $tagihan, int $nominal = 400000,
        string $status = 'menunggu', string $tanggal = '2026-10-10',
        string $bukti = 'bukti-bayar/uji.jpg'): Pembayaran
    {
        if ($bukti !== '') {
    $file = UploadedFile::fake()->image('bukti.jpg');

    Storage::disk('public')->put(
        $bukti,
        file_get_contents($file->getPathname())
    );
}

        return Pembayaran::create([
            'id_tagihan' => $tagihan->id_tagihan,
            'nominal_pembayaran' => $nominal,
            'tanggal_bayar' => $tanggal,
            'bukti_bayar' => $bukti,
            'status_validasi' => $status,
        ]);
    }

    protected function aduan(array $data, array $attributes = []): Aduan
    {
        return Aduan::create(array_replace([
            'id_user' => $data['penghuni']->id,
            'kost_id' => $data['kost']->id,
            'isi_aduan' => 'Lampu kamar mandi rusak',
            'foto_aduan' => null,
            'tanggapan_admin' => null,
            'status' => 'baru',
            'tanggal' => '2026-10-10',
        ], $attributes));
    }

    protected function aturan(array $data, string $isi = 'Dilarang membuat keributan.'): AturanKos
    {
        return AturanKos::create(['kost_id' => $data['kost']->id, 'judul' => 'Aturan Kos', 'isi' => $isi]);
    }

    protected function dataHunian(array $data, array $overrides = []): array
    {
        return array_replace([
            'id_kamar' => $data['kamar']->id_kamar,
            'id_harga_kamar' => $data['harga']->id_harga_kamar,
            'tanggal_masuk' => '2026-10-10',
            'tanggal_keluar' => '2026-12-10',
            'jatuh_tempo_hari' => 8,
            'status' => 'aktif',
        ], $overrides);
    }

    protected function dataBayar(Tagihan $tagihan, array $overrides = []): array
    {
        return array_replace([
            'id_tagihan' => $tagihan->id_tagihan,
            'nominal_pembayaran' => 400000,
            'bukti_bayar' => UploadedFile::fake()->image('bukti.jpg'),
        ], $overrides);
    }

    protected function assertSaldo(Tagihan $tagihan, float $dibayar, float $sisa, string $status): void
    {
        $tagihan->refresh();
        $this->assertSame($dibayar, $tagihan->total_dibayar);
        $this->assertSame($sisa, $tagihan->sisa_tagihan);
        $this->assertSame($status, $tagihan->status);
    }
}
