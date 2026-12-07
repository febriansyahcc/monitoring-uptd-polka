<?php

namespace Tests\Feature\Export;

use App\Models\KwhEngineLog;
use App\Models\KwhFeederLog;
use App\Models\KwhPsLog;
use App\Models\OperationalDisturbance;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\TestCase;

/** Unduh data modul bulanan: Gangguan & kWh Produksi. */
class MonthlyModulesExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(UserSeeder::class);
        Carbon::setTestNow('2026-11-28 09:00:00');
        CarbonImmutable::setTestNow('2026-11-28 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function manager(): User
    {
        return User::where('email', 'manager@pln.co.id')->firstOrFail();
    }

    /** @return list<string> */
    private function csvLines(string $content): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", substr($content, 3)))));
    }

    /** @return array<string, list<array>> nama sheet → baris data (tanpa judul & header) */
    private function xlsxSheets(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $content);
        $reader = new XlsxReader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            $sheets[$sheet->getName()] = array_slice($rows, 4); // 3 judul + header (baris kosong dilewati reader)
        }
        $reader->close();
        @unlink($path);

        return $sheets;
    }

    // ---------------------------------------------------------------- Gangguan

    private function disturbance(string $date, string $time, string $type, ?string $description = null): void
    {
        OperationalDisturbance::create([
            'event_date' => $date,
            'event_time' => $time,
            'disturbance_type' => $type,
            'status' => 'Selesai',
            'description' => $description,
            'operator_name' => 'Operator Uji',
        ]);
    }

    public function test_disturbance_csv_is_chronological_and_follows_filter(): void
    {
        $this->disturbance('2026-10-30', '10:00:00', 'Trip Feeder');
        $this->disturbance('2026-11-05', '14:30:00', 'Pohon Tumbang', 'Ranting; menimpa "SUTM"');
        $this->disturbance('2026-11-05', '08:15:00', 'Sambaran Petir', '=HYPERLINK("x")');

        $response = $this->actingAs($this->manager())->get('/monitoring-gangguan/export?format=csv&month=2026-11');

        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=monitoring-gangguan_2026-11.csv');

        $lines = $this->csvLines($response->streamedContent());
        $this->assertCount(3, $lines);
        $this->assertStringStartsWith('Tanggal;Jam;"Jenis Gangguan";"Status Penanganan";Keterangan', $lines[0]);
        // Kronologis (08:15 sebelum 14:30), formula dinetralkan, ; dan " di-escape.
        $this->assertStringStartsWith('05/11/2026;08:15;"Sambaran Petir";Selesai;"\'=HYPERLINK(""x"")"', $lines[1]);
        $this->assertStringStartsWith('05/11/2026;14:30;"Pohon Tumbang";Selesai;"Ranting; menimpa ""SUTM"""', $lines[2]);
    }

    public function test_disturbance_requires_permission_and_page_still_works(): void
    {
        $this->disturbance('2026-11-05', '08:15:00', 'Trip Feeder');

        // TL Operasi tidak punya monitoring_gangguan.view
        $tlOperasi = User::where('email', 'tl.operasi@pln.co.id')->firstOrFail();
        $this->actingAs($tlOperasi)->get('/monitoring-gangguan/export?format=xlsx')->assertForbidden();

        $this->actingAs($this->manager())
            ->get('/monitoring-gangguan?month=2026-11')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('disturbances', 1));
    }

    // --------------------------------------------------------------------- kWh

    private function seedKwh(): void
    {
        // Stand akhir Oktober = acuan produksi 1 November
        KwhEngineLog::create(['recorded_date' => '2026-10-31', 'engine' => 'CAT_4', 'stand_akhir' => 1000]);
        KwhEngineLog::create(['recorded_date' => '2026-11-01', 'engine' => 'CAT_4', 'stand_akhir' => 1250.5, 'flowmeter_in' => 10]);
        KwhEngineLog::create(['recorded_date' => '2026-11-01', 'engine' => 'GMT_3', 'stand_akhir' => 500]);

        KwhFeederLog::create(['recorded_date' => '2026-11-01', 'feeder' => 'HITU', 'pm800_ex' => 77.25]);
        KwhFeederLog::create(['recorded_date' => '2026-11-02', 'feeder' => 'GALALA_1', 'edmi_mk10_im' => 12]);

        // PS Total per tanggal, diisi manual (tidak harus = kWh PS + kWh Digital)
        KwhPsLog::create(['recorded_date' => '2026-11-01', 'kwh_ps' => 3, 'kwh_digital' => 4, 'ps_total' => 7]);
        KwhPsLog::create(['recorded_date' => '2026-11-02', 'kwh_ps' => 1, 'kwh_digital' => 1.5, 'ps_total' => 3]);
    }

    public function test_kwh_xlsx_has_three_sheets_with_production(): void
    {
        $this->seedKwh();

        $response = $this->actingAs($this->manager())->get('/monitoring-kwh/export?format=xlsx&month=2026-11');
        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=kwh-produksi_2026-11.xlsx');

        $sheets = $this->xlsxSheets($response->streamedContent());
        $this->assertSame(['Engine', 'Penyulang', 'PS Total'], array_keys($sheets));

        // Engine: urut tanggal lalu kode engine (CAT_4 < GMT_3); produksi = selisih stand akhir
        $engine = $sheets['Engine'];
        $this->assertCount(2, $engine);
        $this->assertSame('CAT #4', $engine[0][1]);
        $this->assertEquals(250.5, $engine[0][7]);
        $this->assertSame('GMT #3', $engine[1][1]);
        $this->assertSame('', $engine[1][7] ?? '', 'tanpa stand sebelumnya → produksi kosong, bukan 0');

        $this->assertSame(['Hitu', 'Galala 1 (MVTIC #2)'], array_column($sheets['Penyulang'], 1));
        $this->assertCount(2, $sheets['PS Total']);
        $this->assertEquals(7, $sheets['PS Total'][0][3]);
    }

    public function test_kwh_csv_section_and_validation(): void
    {
        $this->seedKwh();

        $response = $this->actingAs($this->manager())
            ->get('/monitoring-kwh/export?format=csv&month=2026-11&section=ps_total');
        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=kwh-produksi_ps_total_2026-11.csv');

        $lines = $this->csvLines($response->streamedContent());
        $this->assertStringStartsWith('Tanggal;"kWh PS";"kWh Digital";"PS Total (kWh)"', $lines[0]);
        $this->assertStringStartsWith('02/11/2026;1;1,5;3;', $lines[2]);

        $this->actingAs($this->manager())
            ->getJson('/monitoring-kwh/export?format=csv&section=solar')
            ->assertStatus(422)->assertJsonValidationErrors('section');
    }

    public function test_kwh_range_spans_months(): void
    {
        $this->seedKwh();

        $response = $this->actingAs($this->manager())
            ->get('/monitoring-kwh/export?format=csv&mode=range&start=2026-10&end=2026-11');

        $response->assertHeader('content-disposition', 'attachment; filename=kwh-produksi_engine_2026-10_2026-11.csv');
        $this->assertCount(4, $this->csvLines($response->streamedContent()), 'header + 3 baris engine (Okt & Nov)');
    }

    // ------------------------------------------------------- bug filter bulan

    public function test_month_filter_does_not_overflow_on_day_30(): void
    {
        Carbon::setTestNow('2026-11-30 09:00:00');
        KwhEngineLog::create(['recorded_date' => '2026-02-10', 'engine' => 'CAT_4', 'stand_akhir' => 1]);
        $this->disturbance('2026-02-10', '08:00:00', 'Trip Feeder');

        $this->actingAs($this->manager())->get('/monitoring-kwh?month=2026-02')
            ->assertInertia(fn ($page) => $page->where('selectedMonth', '2026-02')->has('engineLogs', 1));
        $this->actingAs($this->manager())->get('/monitoring-gangguan?month=2026-02')
            ->assertInertia(fn ($page) => $page->has('disturbances', 1));
    }
}
