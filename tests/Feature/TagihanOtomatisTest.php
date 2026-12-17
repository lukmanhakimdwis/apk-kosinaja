<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Kost;
use App\Models\KamarKost;
use App\Models\HargaKamar;
use App\Models\PeriodePenagihan;
use App\Models\RiwayatHunian;
use App\Models\Tagihan;
use App\Notifications\PenghuniDiterima;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

class TagihanOtomatisTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | HELPER MEMBUAT USER
    |--------------------------------------------------------------------------
    */

    private function buatUser(
        string $username,
        string $nama,
        string $nik,
        string $role,
        string $noHp
    ): User {
        return User::create([
            'username' => $username,
            'nik' => $nik,
            'nama' => $nama,
            'password' => bcrypt('password123'),
            'no_hp' => $noHp,
            'role' => $role,
            'status' => 'aktif',
            'must_change_password' => false,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER MEMBUAT KOST
    |--------------------------------------------------------------------------
    */

    private function buatKost(User $admin, string $nama): Kost
    {
        return Kost::create([
            'nama_kost' => $nama,
            'alamat' => 'Jl. Raya Banyuwangi',
            'deskripsi' => 'Kos untuk pengujian',
            'foto_kost' => [],
            'lokasi' => 'https://maps.google.com/',
            'id_user' => $admin->id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER MEMBUAT RIWAYAT PENGAJUAN
    |--------------------------------------------------------------------------
    */

    private function buatRiwayat(
        User $penghuni,
        Kost $kost
    ): RiwayatHunian {
        return RiwayatHunian::create([
            'id_user' => $penghuni->id,
            'id_kost' => $kost->id,
            'id_kamar' => null,
            'tanggal_masuk' => '2026-10-12',
            'tanggal_keluar' => null,
            'status' => 'menunggu',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER DATA PENGAJUAN
    |--------------------------------------------------------------------------
    */

    private function buatDataPengajuan(): array
    {
        $admin = $this->buatUser(
            'admin_pengajuan_test',
            'Admin Kos Jelita',
            '3507010101010001',
            'admin kost',
            '085733553160'
        );

        $kost = $this->buatKost($admin, 'Kos Jelita');

        $kamar = KamarKost::create([
            'id_kost' => $kost->id,
            'nama_kamar' => 'Kamar Jelita',
            'nomor_kamar' => '01',
            'ukuran_kamar' => '3x3 meter',
            'foto_kamar' => [],
        ]);

        $periode = PeriodePenagihan::firstOrCreate(
            [
                'periode_penagihan' => 'Bulanan',
            ],
            [
                'jumlah_interval' => 1,
                'satuan_interval' => 'bulan',
            ]
        );

        $harga = HargaKamar::create([
            'id_kamar' => $kamar->id_kamar,
            'harga' => 1500000,
            'id_periode' => $periode->id_penagihan,
            'isactive' => true,
        ]);

        $penghuni = $this->buatUser(
            'shavira_test',
            'ShaviraNindya',
            '3507010101010002',
            'penghuni kost',
            '085733553161'
        );

        $riwayat = $this->buatRiwayat(
            $penghuni,
            $kost
        );

        return [
            'admin' => $admin,
            'kost' => $kost,
            'kamar' => $kamar,
            'periode' => $periode,
            'harga' => $harga,
            'penghuni' => $penghuni,
            'riwayat' => $riwayat,
        ];
    }

    private function setujui(array $data, string $status = 'aktif')
    {
        return $this->actingAs($data['admin'])->put(route('admin.pengajuan.approve', [
            'riwayatHunian' => $data['riwayat']->id_riwayat_hunian,
        ]), [
            'id_kamar' => $data['kamar']->id_kamar,
            'tanggal_masuk' => '2026-10-12',
            'tanggal_keluar' => '2026-12-12',
            'id_harga_kamar' => $data['harga']->id_harga_kamar,
            'jatuh_tempo_hari' => 5,
            'status' => $status,
        ]);
    }

    public function test_tc_198_tagihan_dibuat_otomatis_saat_penghuni_disetujui(): void
    {
        Notification::fake();
        $data = $this->buatDataPengajuan();
        $this->assertDatabaseCount('tagihans', 0);
        $this->setujui($data)->assertRedirect(route('admin.pengajuan.index'))->assertSessionHas('success');
        $this->assertSame('aktif', $data['riwayat']->fresh()->status);
        $this->assertDatabaseCount('tagihans', 2);
        $this->assertSame(2, Tagihan::where('id_user', $data['penghuni']->id)
            ->where('id_kamar', $data['kamar']->id_kamar)
            ->where('id_harga_kamar', $data['harga']->id_harga_kamar)
            ->where('status', 'pending')->count());
    }

    public function test_tc_199_penghuni_antrian_tidak_mendapat_tagihan(): void
    {
        Notification::fake();
        $data = $this->buatDataPengajuan();
        $this->assertDatabaseCount('tagihans', 0);
        $this->setujui($data, 'antrian')->assertRedirect(route('admin.pengajuan.index'))->assertSessionHas('success');
        $this->assertSame('antrian', $data['riwayat']->fresh()->status);
        $this->assertDatabaseCount('tagihans', 0);
    }

    public function test_tc_200_periode_dan_jatuh_tempo_tagihan_sesuai(): void
    {
        Notification::fake();
        $data = $this->buatDataPengajuan();
        $this->setujui($data)->assertRedirect(route('admin.pengajuan.index'))->assertSessionHas('success');
        $tagihan = Tagihan::where('id_user', $data['penghuni']->id)->orderBy('tanggal_mulai')->get();
        $this->assertCount(2, $tagihan);
        $this->assertSame([
            ['2026-10-12', '2026-11-11', '2026-10-17'],
            ['2026-11-12', '2026-12-11', '2026-11-17'],
        ], $tagihan->map(fn ($t) => [
            $t->tanggal_mulai->toDateString(),
            $t->tanggal_selesai->toDateString(),
            $t->tanggal_jatuh_tempo->toDateString(),
        ])->all());
    }

    public function test_tc_201_persetujuan_ulang_tidak_menduplikasi_tagihan(): void
    {
        Notification::fake();
        $data = $this->buatDataPengajuan();
        $this->setujui($data)->assertRedirect(route('admin.pengajuan.index'))->assertSessionHas('success');
        $this->assertDatabaseCount('tagihans', 2);
        $sebelum = Tagihan::orderBy('id_tagihan')->get()->toArray();
        $this->setujui($data)->assertNotFound();
        $this->assertSame($sebelum, Tagihan::orderBy('id_tagihan')->get()->toArray());
        $this->assertSame('aktif', $data['riwayat']->fresh()->status);
    }
}
