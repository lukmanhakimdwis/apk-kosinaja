<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Qa07ProfilTimezoneTest extends KosinAjaScenarioTestCase
{
    public static function skenarioWaktu(): array
    {
        return [
            'Retesting Admin Kos' => [
                'admin kost',
                '2026-12-18 18:00:00',
                '19 Dec 2026, 01:00 WIB',
            ],

            'Retesting Super Admin' => [
                'super admin',
                '2026-12-18 18:00:00',
                '19 Dec 2026, 01:00 WIB',
            ],

            'Regression Admin Kos pergantian tahun' => [
                'admin kost',
                '2026-12-31 17:00:00',
                '01 Jan 2027, 00:00 WIB',
            ],

            'Regression Super Admin pergantian tahun' => [
                'super admin',
                '2026-12-31 17:00:00',
                '01 Jan 2027, 00:00 WIB',
            ],

            'Regression Admin Kos tanggal sama' => [
                'admin kost',
                '2026-12-19 05:04:00',
                '19 Dec 2026, 12:04 WIB',
            ],

            'Regression Super Admin tanggal sama' => [
                'super admin',
                '2026-12-19 05:04:00',
                '19 Dec 2026, 12:04 WIB',
            ],
        ];
    }

    #[DataProvider('skenarioWaktu')]
    public function test_qa07_waktu_profil_sesuai_wib(
        string $role,
        string $waktuUtc,
        string $waktuWib
    ): void {
        app()->setLocale('en');
        Carbon::setLocale('en');

        if ($role === 'admin kost') {
            $data = $this->kos();

            $user = $data['admin'];

            $route = 'admin.profil.index';

            $label = 'Tanggal Pendaftaran';
        } else {
            $user = $this->user(
                'super admin',
                'Super Admin QA07'
            );

            $route = 'superadmin.profil';

            $label = 'Bergabung Sejak';
        }

        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'created_at' => $waktuUtc,
            ]);

        $user->refresh();

        // Pemeriksaan tampilan profil pertama.
        $this->actingAs($user)
            ->get(route($route))
            ->assertOk()
            ->assertSee($label)
            ->assertSee($waktuWib);

        // Pemeriksaan setelah reload halaman.
        $this->get(route($route))
            ->assertOk()
            ->assertSee($waktuWib);

        // Memastikan timestamp asli tetap UTC.
        $this->assertSame(
            $waktuUtc,
            DB::table('users')
                ->where('id', $user->id)
                ->value('created_at')
        );
    }
}