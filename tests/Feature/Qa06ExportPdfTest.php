<?php

namespace Tests\Feature;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Qa06ExportPdfTest extends KosinAjaScenarioTestCase
{
    public static function skenarioPeriode(): array
    {
        return [
            'Retesting 31 Maret' => [
                '2026-03-31', '2026-02', 'Februari 2026'
            ],
            'Regression 29 Maret' => [
                '2026-03-29', '2026-02', 'Februari 2026'
            ],
            'Regression 31 Mei' => [
                '2026-05-31', '2026-04', 'April 2026'
            ],
            'Regression tahun kabisat' => [
                '2028-03-31', '2028-02', 'Februari 2028'
            ],
        ];
    }

    #[DataProvider('skenarioPeriode')]
    public function test_qa06_periode_pdf_tidak_bergeser(
        string $tanggalServer,
        string $periode,
        string $judulPeriode
    ): void {
        app()->setLocale('id');
        Carbon::setLocale('id');

        $this->travelTo(
            Carbon::parse(
                $tanggalServer . ' 12:00:00',
                'Asia/Jakarta'
            )
        );

$data = $this->hunian($this->kos());
$tagihan = $this->tagihan($data);

$awalBulan = Carbon::createFromFormat(
    '!Y-m',
    $periode,
    'UTC'
);

$tagihan->forceFill([
    'tanggal_mulai' => $awalBulan->copy()->startOfMonth()->toDateString(),
    'tanggal_selesai' => $awalBulan->copy()->endOfMonth()->toDateString(),
    'tanggal_jatuh_tempo' => $awalBulan->copy()->addDays(19)->toDateString(),
])->save();

        $pembayaran = $this->pembayaran(
            $tagihan,
            500,
            'diterima',
            $periode . '-12 05:00:00',
            ''
        );

        $generator = Pdf::getFacadeRoot();

        Pdf::shouldReceive('loadView')
            ->once()
            ->andReturnUsing(
                function ($view, $data) use (
                    $pembayaran,
                    $periode,
                    $judulPeriode,
                    $generator
                ) {
                    $this->assertSame(
                        'admin.tagihan.pdf',
                        $view
                    );

                    $this->assertSame(
                        $periode,
                        $data['bulanInput']
                    );

                    $this->assertSame(
                        [$pembayaran->id_pembayaran],
                        $data['pembayaran']->modelKeys()
                    );

                    $this->assertEquals(
                        500,
                        $data['totalNominal']
                    );

                    $html = view($view, $data)->render();

                    $this->assertStringContainsString(
                        'Periode: ' . $judulPeriode,
                        $html
                    );

                    return $generator->loadView($view, $data);
                }
            );

        $response = $this->actingAs($data['admin'])
            ->get(route('admin.tagihan.export-pdf', [
                'bulan' => $periode,
            ]));

        $response->assertOk();

        $response->assertDownload(
            'laporan-pembayaran-' . $periode . '.pdf'
        );

        $this->assertStringStartsWith(
            '%PDF-',
            $response->getContent()
        );

        file_put_contents(
            storage_path(
                'app/QA06-' . $tanggalServer . '.pdf'
            ),
            $response->getContent()
        );
    }
}