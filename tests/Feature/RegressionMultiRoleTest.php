<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Kost;
use App\Models\KamarKost;
use App\Models\RiwayatHunian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegressionMultiRoleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Membuat akun pengguna untuk pengujian regresi.
     */
    private function buatUser(
        string $role,
        bool $mustChangePassword = false
    ): User {
        return User::create([
            'username' => 'regresi_' . uniqid(),
            'nik' => (string) random_int(
                1000000000000000,
                9999999999999999
            ),
            'nama' => 'User Pengujian Regresi',
            'password' => Hash::make('Password123'),
            'no_hp' => '081234567890',
            'role' => $role,
            'status' => 'aktif',
            'must_change_password' => $mustChangePassword,
        ]);
    }

    /**
     * Membuat Admin Kost beserta data kos.
     */
    private function buatAdminKost(): User
    {
        $admin = $this->buatUser('admin kost');

        Kost::create([
            'nama_kost' => 'Kost Pengujian Regresi',
            'alamat' => 'Jl. Raya Jember, Banyuwangi',
            'deskripsi' => 'Data dummy pengujian regresi',
            'foto_kost' => [],
            'lokasi' => 'https://maps.google.com/',
            'id_user' => $admin->id,
        ]);

        return $admin;
    }

    /**
 * Membuat Penghuni Kost yang sudah memiliki hunian aktif.
 */
private function buatPenghuniAktif(): User
{
    $admin = $this->buatAdminKost();

    $kost = $admin->kost()->firstOrFail();

    $kamar = KamarKost::create([
        'id_kost' => $kost->id,
        'nama_kamar' => 'Kamar Regresi',
        'nomor_kamar' => '01',
        'ukuran_kamar' => '3x3 meter',
        'foto_kamar' => [],
    ]);

    $penghuni = $this->buatUser('penghuni kost');

    RiwayatHunian::create([
        'id_user' => $penghuni->id,
        'id_kost' => $kost->id,
        'id_kamar' => $kamar->id_kamar,
        'tanggal_masuk' => now()->subDays(7)->toDateString(),
        'tanggal_keluar' => null,
        'status' => 'aktif',
    ]);

    return $penghuni;
}

    /**
     * REG-01
     * Login dengan password tidak valid.
     */
    public function test_reg_01_login_invalid_ditolak(): void
    {
        $user = $this->buatUser('admin kost');

        $response = $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => 'PasswordSalah123',
        ]);

        $response->assertSessionHasErrors([
            'username' => 'Username atau password salah.',
        ]);

        $this->assertGuest();
    }

    /**
     * REG-02 sampai REG-07
     * Daftar halaman yang boleh diakses Penghuni Kost.
     */
    public static function halamanPenghuni(): array
    {
        return [
            'REG-02 Dashboard' => [
                'penghuni.dashboard',
            ],
            'REG-03 Pembayaran' => [
                'penghuni.pembayaran.index',
            ],
            'REG-04 Riwayat Pembayaran' => [
                'penghuni.riwayat-pembayaran',
            ],
            'REG-05 Aduan' => [
                'penghuni.aduan.index',
            ],
            'REG-06 Aturan Kost' => [
                'penghuni.aturan.index',
            ],
            'REG-07 Profil' => [
                'penghuni.profil.index',
            ],
        ];
    }

    #[DataProvider('halamanPenghuni')]
public function test_penghuni_dapat_mengakses_halaman_sesuai_role(
    string $routeName
): void {
    // Dashboard hanya dapat diakses penghuni
    // yang memiliki hunian aktif.
    $penghuni = $routeName === 'penghuni.dashboard'
        ? $this->buatPenghuniAktif()
        : $this->buatUser('penghuni kost');

    $response = $this->actingAs($penghuni)
        ->get(route($routeName));

    $response->assertOk();

    $this->assertAuthenticatedAs($penghuni);

    if ($routeName === 'penghuni.dashboard') {
        $response->assertViewIs('penghuni.dashboard');

        $response->assertViewHas(
            'hunianAktif',
            function ($hunian) use ($penghuni) {
                return $hunian->id_user == $penghuni->id
                    && $hunian->status === 'aktif';
            }
        );
    }
}
    /**
     * REG-08
     * Penghuni Kost tidak boleh mengakses informasi kos admin.
     */
    public function test_reg_08_penghuni_ditolak_mengakses_admin_kost(): void
    {
        $penghuni = $this->buatUser('penghuni kost');

        $response = $this->actingAs($penghuni)
            ->get(route('admin.kost.index'));

        $response->assertForbidden();
    }

    /**
     * REG-09
     * Penghuni Kost tidak boleh mengakses dashboard Super Admin.
     */
    public function test_reg_09_penghuni_ditolak_mengakses_superadmin(): void
    {
        $penghuni = $this->buatUser('penghuni kost');

        $response = $this->actingAs($penghuni)
            ->get(route('superadmin.dashboard'));

        $response->assertForbidden();
    }

    /**
     * REG-10 sampai REG-20
     * Daftar halaman yang boleh diakses Admin Kost.
     */
    public static function halamanAdminKost(): array
    {
        return [
            'REG-10 Dashboard' => [
                'admin.dashboard',
            ],
            'REG-11 Informasi Kost' => [
                'admin.kost.index',
            ],
            'REG-12 Kelola Kamar' => [
                'admin.kamar.index',
            ],
            'REG-13 Pengajuan Penghuni' => [
                'admin.pengajuan.index',
            ],
            'REG-14 Penghuni Aktif' => [
                'admin.penghuni.aktif',
            ],
            'REG-15 Penghuni Antrian' => [
                'admin.penghuni.antrian',
            ],
            'REG-16 Penghuni Nonaktif' => [
                'admin.penghuni.nonaktif',
            ],
            'REG-17 Tagihan' => [
                'admin.tagihan.index',
            ],
            'REG-18 Aduan' => [
                'admin.aduan.index',
            ],
            'REG-19 Aturan Kost' => [
                'admin.aturan.index',
            ],
            'REG-20 Profil' => [
                'admin.profil.index',
            ],
        ];
    }

    #[DataProvider('halamanAdminKost')]
    public function test_admin_kost_dapat_mengakses_halaman_sesuai_role(
        string $routeName
    ): void {
        $admin = $this->buatAdminKost();

        $response = $this->actingAs($admin)
            ->get(route($routeName));

        $response->assertOk();

        $this->assertAuthenticatedAs($admin);
    }

    /**
     * REG-21
     * Admin Kost tidak boleh mengakses dashboard Super Admin.
     */
    public function test_reg_21_admin_kost_ditolak_mengakses_superadmin(): void
    {
        $admin = $this->buatAdminKost();

        $response = $this->actingAs($admin)
            ->get(route('superadmin.dashboard'));

        $response->assertForbidden();
    }

    /**
     * REG-22
     * Super Admin wajib mengganti password awal.
     */
    public function test_reg_22_superadmin_wajib_mengganti_password_awal(): void
    {
        $superadmin = $this->buatUser(
            'super admin',
            true
        );

        $response = $this->actingAs($superadmin)
            ->get(route('superadmin.dashboard'));

        $response->assertRedirect(
            route('password.force')
        );

        $this->assertAuthenticatedAs($superadmin);

        $this->assertTrue(
            $superadmin->fresh()->must_change_password
        );

        $this->get(route('password.force'))
            ->assertOk();
    }

    /**
 * REG-23
 * Penghuni tanpa hunian aktif tidak dapat
 * mengakses dashboard penghuni.
 */
public function test_reg_23_penghuni_tanpa_hunian_aktif_diarahkan_ke_home(): void
{
    $penghuni = $this->buatUser('penghuni kost');

    $this->assertDatabaseMissing('riwayat_hunians', [
        'id_user' => $penghuni->id,
        'status' => 'aktif',
    ]);

    $response = $this->actingAs($penghuni)
        ->get(route('penghuni.dashboard'));

    $response->assertStatus(302);
    $response->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($penghuni);
}
}