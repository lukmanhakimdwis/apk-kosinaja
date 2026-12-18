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
use App\Notifications\AdminKostBaru;
use App\Notifications\AduanBaru;
use App\Models\Aduan;

class NotifikasiTest extends TestCase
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

    private function cekNotifikasi(User $user, string $type, string $key, int $id): void
    {
        $notification = $user->notifications()->where('type', $type)->get()
            ->first(fn ($n) => (int) ($n->data[$key] ?? 0) === $id);
        $this->assertNotNull($notification);
        $this->assertNull($notification->read_at);
        $this->actingAs($user)->get(route('notifications.index'))->assertOk()
            ->assertViewHas('notifications', fn ($items) => $items->contains('id', $notification->id))
            ->assertSee($notification->data['title'])->assertSee($notification->data['message']);
    }

    public function test_tc_208_superadmin_menerima_notifikasi_registrasi(): void
    {
        $super = $this->buatUser('super_notif', 'Super Admin', '3507010101010003', 'super admin', '085733553163');
        $this->post(route('register.admin.store'), [
    'nama' => 'Admin Notifikasi',
    'nik' => '3201234567890123',
    'username' => 'admin_notifikasi',
    'no_hp' => '085733553160',
    'password' => 'Naura123',
    'password_confirmation' => 'Naura123',
    'nama_kost' => 'Kos Notifikasi',
    'alamat' => 'Jl. Raya Banyuwangi',
    'g-recaptcha-response' => $this->fakeRecaptcha(),
])->assertRedirect(route('login'))
  ->assertSessionHasNoErrors();
        $admin = User::where('username', 'admin_notifikasi')->firstOrFail();
        $this->cekNotifikasi($super, AdminKostBaru::class, 'admin_id', $admin->id);
        $this->assertSame(0, $admin->notifications()->where('type', AdminKostBaru::class)->count());
    }

    public function test_tc_209_admin_menerima_notifikasi_aduan(): void
    {
        $data = $this->buatDataPengajuan();
        $this->setujui($data)->assertSessionHas('success');
        $lain = $this->buatUser('admin_lain', 'Admin Lain', '3507010101010004', 'admin kost', '085733553164');
        $this->buatKost($lain, 'Kos Lain');
        $this->actingAs($data['penghuni'])->post(route('penghuni.aduan.store'), [
            'isi_aduan' => 'Lampu kamar perlu diperbaiki.',
        ])->assertRedirect(route('penghuni.aduan.index'))->assertSessionHasNoErrors();
        $aduan = Aduan::where('id_user', $data['penghuni']->id)->firstOrFail();
        $this->cekNotifikasi($data['admin'], AduanBaru::class, 'aduan_id', $aduan->id_aduan);
        $this->assertSame(0, $lain->notifications()->where('type', AduanBaru::class)->count());
    }

    public function test_tc_210_penghuni_menerima_notifikasi_persetujuan(): void
    {
        $data = $this->buatDataPengajuan();
        $this->setujui($data)->assertSessionHas('success');
        $this->cekNotifikasi($data['penghuni'], PenghuniDiterima::class, 'riwayat_hunian_id', $data['riwayat']->id_riwayat_hunian);
    }

    public function test_tc_211_notifikasi_terisolasi_antar_pengguna(): void
    {
        $data = $this->buatDataPengajuan();
        $this->setujui($data)->assertSessionHas('success');
        $notification = $data['penghuni']->notifications()->where('type', PenghuniDiterima::class)->firstOrFail();
        $this->actingAs($data['admin'])->get(route('notifications.index'))->assertOk()
            ->assertViewHas('notifications', fn ($items) => !$items->contains('id', $notification->id))
            ->assertDontSee($notification->data['message']);
        $this->get(route('notifications.read', $notification->id))->assertNotFound();
        $this->assertNull($notification->fresh()->read_at);
        $this->actingAs($data['penghuni'])->get(route('notifications.read', $notification->id))
            ->assertRedirect($notification->data['url']);
        $this->assertNotNull($notification->fresh()->read_at);
    }
}
