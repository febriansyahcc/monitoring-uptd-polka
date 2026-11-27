<?php

namespace Tests\Feature\Export;

use App\Exports\Contracts\Exportable;
use App\Exports\ExportWriter;
use App\Exports\Support\ExportColumn;
use App\Exports\Support\ExportPeriod;
use App\Exports\Support\ExportSheet;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use OpenSpout\Reader\XLSX\Options as XlsxReaderOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class ExportWriterTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function export(?ExportPeriod $period = null): Exportable
    {
        $period ??= ExportPeriod::months(CarbonImmutable::create(2026, 11), CarbonImmutable::create(2026, 11));

        return new class($period) implements Exportable
        {
            public function __construct(private ExportPeriod $period) {}

            public function title(): string
            {
                return 'Monitoring Uji';
            }

            public function filenamePrefix(): string
            {
                return 'monitoring-uji';
            }

            public function period(): ExportPeriod
            {
                return $this->period;
            }

            public function sheets(): array
            {
                $columns = [
                    ExportColumn::date('Tanggal'),
                    ExportColumn::time('Jam'),
                    ExportColumn::text('Keterangan'),
                    ExportColumn::integer('Jumlah'),
                    ExportColumn::decimal('Volume (L)', 2),
                ];

                // Generator: baris dibaca lazy.
                $rows = (function () {
                    yield ['2026-11-01', '08:30:00', 'Normal', 3, 1234.5];
                    yield ['2026-11-02', null, '=SUM(A1)', null, -0.25];
                    yield ['2026-11-03', '14:00', '-', 0, 0];
                })();

                return [
                    new ExportSheet('utama', 'Data Utama', $columns, $rows),
                    new ExportSheet('lain', 'Data Lain', [ExportColumn::text('Kode')], [['A1']]),
                ];
            }
        };
    }

    private function content(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    public function test_csv_uses_bom_semicolon_and_indonesian_decimals(): void
    {
        $response = (new ExportWriter)->download($this->export(), 'csv');
        $content = $this->content($response);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('monitoring-uji_utama_2026-11.csv', $response->headers->get('Content-Disposition'));

        $lines = array_values(array_filter(explode("\n", substr($content, 3))));
        $this->assertSame('Tanggal;Jam;Keterangan;Jumlah;"Volume (L)"', trim($lines[0]));
        $this->assertSame('01/11/2026;08:30;Normal;3;1234,5', trim($lines[1]));
        // Sel kosong tetap kosong (bukan 0); teks berawalan "=" dinetralkan.
        $this->assertSame("02/11/2026;;'=SUM(A1);;-0,25", trim($lines[2]));
        // Penanda "-" dan nilai 0 asli tetap apa adanya.
        $this->assertSame('03/11/2026;14:00;-;0;0', trim($lines[3]));
        $this->assertCount(4, $lines, 'CSV hanya berisi satu sheet');
    }

    public function test_csv_can_pick_section_and_rejects_unknown(): void
    {
        $response = (new ExportWriter)->download($this->export(), 'csv', 'lain');
        $content = $this->content($response);

        $this->assertStringContainsString('monitoring-uji_lain_2026-11.csv', $response->headers->get('Content-Disposition'));
        $this->assertSame(['Kode', 'A1'], array_values(array_filter(array_map('trim', explode("\n", substr($content, 3))))));

        $this->expectException(\InvalidArgumentException::class);
        (new ExportWriter)->download($this->export(), 'csv', 'tidak-ada');
    }

    public function test_xlsx_has_title_rows_typed_cells_and_all_sheets(): void
    {
        CarbonImmutable::setTestNow('2026-11-28 10:15:00');
        $period = ExportPeriod::days(CarbonImmutable::create(2026, 11, 1), CarbonImmutable::create(2026, 11, 15));

        $response = (new ExportWriter)->download($this->export($period), 'xlsx', null, 'Operator Uji');
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('monitoring-uji_2026-11-01_2026-11-15.xlsx', $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $this->content($response));

        $readerOptions = new XlsxReaderOptions;
        $readerOptions->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new XlsxReader($readerOptions);
        $reader->open($path);

        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            $sheets[$sheet->getName()] = $rows;
        }
        $reader->close();
        @unlink($path);

        $this->assertSame(['Data Utama', 'Data Lain'], array_keys($sheets));

        $rows = $sheets['Data Utama'];
        $this->assertSame(config('app.name').' — Monitoring Uji', $rows[0][0]);
        $this->assertSame('Periode: 1 November 2026 – 15 November 2026', $rows[1][0]);
        $this->assertSame('Diunduh: 28/11/2026 10:15 oleh Operator Uji', $rows[2][0]);
        $this->assertSame(['Tanggal', 'Jam', 'Keterangan', 'Jumlah', 'Volume (L)'], $rows[4]);

        // Data mulai baris ke-6: tanggal & angka tersimpan sebagai nilai asli.
        $this->assertInstanceOf(DateTimeInterface::class, $rows[5][0]);
        $this->assertSame('2026-11-01', $rows[5][0]->format('Y-m-d'));
        $this->assertSame('08:30', $rows[5][1]);
        $this->assertSame(3, $rows[5][3]);
        $this->assertEquals(1234.5, $rows[5][4]);

        // XLSX: teks ditulis apa adanya (string cell tidak dievaluasi Excel), kosong tetap kosong.
        $this->assertSame('=SUM(A1)', $rows[6][2]);
        $this->assertSame('', $rows[6][3] ?? '');

        $this->assertSame([['A1']], array_slice($sheets['Data Lain'], 5));
    }

    public function test_rejects_unknown_format(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ExportWriter)->download($this->export(), 'pdf');
    }

    public function test_period_slug_and_label(): void
    {
        $single = ExportPeriod::months(CarbonImmutable::create(2026, 11), CarbonImmutable::create(2026, 11));
        $this->assertSame('2026-11', $single->slug());
        $this->assertSame('November 2026', $single->label());

        $range = ExportPeriod::months(CarbonImmutable::create(2026, 1), CarbonImmutable::create(2026, 3));
        $this->assertSame('2026-01_2026-03', $range->slug());
        $this->assertSame('Januari 2026 – Maret 2026', $range->label());

        $day = ExportPeriod::days(CarbonImmutable::create(2026, 8, 17), CarbonImmutable::create(2026, 8, 17));
        $this->assertSame('2026-08-17', $day->slug());
        $this->assertSame('17 Agustus 2026', $day->label());
        $this->assertTrue($day->end->isSameDay($day->start) && $day->end->format('H:i:s') === '23:59:59');
    }
}
