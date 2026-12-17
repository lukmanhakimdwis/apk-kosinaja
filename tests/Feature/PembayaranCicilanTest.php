<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Kost;
use App\Models\KamarKost;
use App\Models\PeriodePenagihan;
use App\Models\HargaKamar;
use App\Models\Tagihan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PembayaranCicilanTest extends TestCase
{
    use RefreshDatabase;

    private function buatTagihan(): array
    {
        $penghuni = User::create([
            'nama' => 'Penghuni Pengujian',
            'nik' => (string) random_int(1000000000000000, 9999999999999999),
            'username' => 'penghuni_' . uniqid(),
            'no_hp' => '081234567890',
            'password' => Hash::make('Password123'),
            'role' => 'penghuni kost',
            'status' => 'aktif',
            'must_change_password' => false,
        ]);

        $admin = User::create([
            'nama' => 'Admin Pengujian',
            'nik' => (string) random_int(1000000000000000, 9999999999999999),
            'username' => 'admin_' . uniqid(),
            'no_hp' => '081234567891',
            'password' => Hash::make('Password123'),
            'role' => 'admin kost',
            'status' => 'aktif',
            'must_change_password' => false,
        ]);

        $kost = Kost::create([
            'nama_kost' => 'Kost Pengujian',
            'alamat' => 'Jalan Pengujian',
            'id_user' => $admin->id,
        ]);

        $kamar = KamarKost::create([
            'id_kost' => $kost->id,
            'nama_kamar' => 'Kamar A',
            'nomor_kamar' => 'A-' . uniqid(),
            'ukuran_kamar' => '3x3',
        ]);

        $periode = PeriodePenagihan::create([
            'periode_penagihan' => 'Bulanan ' . uniqid(),
            'jumlah_interval' => 1,
            'satuan_interval' => 'bulan',
        ]);

        $harga = HargaKamar::create([
            'id_kamar' => $kamar->id_kamar,
            'harga' => 1000000,
            'isactive' => true,
            'id_periode' => $periode->id_penagihan,
        ]);

        $tagihan = Tagihan::create([
            'id_kamar' => $kamar->id_kamar,
            'id_user' => $penghuni->id,
            'id_harga_kamar' => $harga->id_harga_kamar,
            'tanggal_mulai' => now()->startOfMonth()->toDateString(),
            'tanggal_selesai' => now()->endOfMonth()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(7)->toDateString(),
            'status' => 'pending',
        ]);

        return [$penghuni, $tagihan];
    }

    public function test_tc_204_pembayaran_sebagian_tagihan(): void
    {
        Storage::fake('public');
        [$penghuni, $tagihan] = $this->buatTagihan();
        $this->actingAs($penghuni)->post(route('penghuni.pembayaran.store'), [
            'id_tagihan' => $tagihan->id_tagihan,
            'nominal_pembayaran' => 500000,
            'bukti_bayar' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect(route('penghuni.pembayaran.index'));
        $this->assertDatabaseHas('pembayarans', [
            'id_tagihan' => $tagihan->id_tagihan,
            'nominal_pembayaran' => 500000,
            'status_validasi' => 'menunggu',
        ]);
        $this->assertSame(1000000.0, $tagihan->fresh()->sisa_tagihan);
        Storage::disk('public')->assertExists($tagihan->pembayaran()->firstOrFail()->bukti_bayar);
    }

    public function test_tc_205_nominal_nol_negatif_dan_di_bawah_minimum_ditolak(): void
    {
        Storage::fake('public');
        [$penghuni, $tagihan] = $this->buatTagihan();
        foreach ([0, -1000, 999] as $nominal) {
            $this->actingAs($penghuni)->post(route('penghuni.pembayaran.store'), [
                'id_tagihan' => $tagihan->id_tagihan,
                'nominal_pembayaran' => $nominal,
                'bukti_bayar' => UploadedFile::fake()->image('bukti.jpg'),
            ])->assertSessionHasErrors('nominal_pembayaran');
            $this->assertDatabaseMissing('pembayarans', ['id_tagihan' => $tagihan->id_tagihan]);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_tc_206_nominal_melebihi_sisa_tagihan_ditolak(): void
    {
        Storage::fake('public');
        [$penghuni, $tagihan] = $this->buatTagihan();
        $tagihan->pembayaran()->create([
            'nominal_pembayaran' => 400000,
            'tanggal_bayar' => now(),
            'bukti_bayar' => 'bukti-bayar/sebelumnya.jpg',
            'status_validasi' => 'diterima',
        ]);
        $this->assertSame(600000.0, $tagihan->fresh()->sisa_tagihan);
        $this->actingAs($penghuni)->post(route('penghuni.pembayaran.store'), [
            'id_tagihan' => $tagihan->id_tagihan,
            'nominal_pembayaran' => 700000,
            'bukti_bayar' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHas('error', 'Nominal melebihi sisa tagihan.');
        $this->assertSame(1, $tagihan->pembayaran()->count());
        $this->assertSame(600000.0, $tagihan->fresh()->sisa_tagihan);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_tc_207_nominal_atau_bukti_kosong_ditolak(): void
    {
        Storage::fake('public');
        [$penghuni, $tagihan] = $this->buatTagihan();
        $this->actingAs($penghuni)->post(route('penghuni.pembayaran.store'), [
            'id_tagihan' => $tagihan->id_tagihan,
            'bukti_bayar' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasErrors('nominal_pembayaran');
        $this->assertDatabaseMissing('pembayarans', ['id_tagihan' => $tagihan->id_tagihan]);
        $this->actingAs($penghuni)->post(route('penghuni.pembayaran.store'), [
            'id_tagihan' => $tagihan->id_tagihan,
            'nominal_pembayaran' => 500000,
        ])->assertSessionHasErrors('bukti_bayar');
        $this->assertDatabaseMissing('pembayarans', ['id_tagihan' => $tagihan->id_tagihan]);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
