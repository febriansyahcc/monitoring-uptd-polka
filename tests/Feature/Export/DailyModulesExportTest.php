<?php

namespace Tests\Feature\Export;

use App\Http\Controllers\CurrentMonitoringController;
use App\Models\AbcEngineAreaLog;
use App\Models\CurrentLogRecord;
use App\Models\EngineAreaLog;
use App\Models\EngineControlPanelLog;
use App\Models\Feeder;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\FeederSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\TestCase;

/** Unduh data modul harian: Operasi Engine & Monitoring Arus. */
class DailyModulesExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([FeederSeeder::class, UserSeeder::class]);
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

    /** @return list<list<string>> baris CSV terurai (tanpa BOM) */
    private function csv(string $content): array
    {
        $lines = array_values(array_filter(explode("\n", substr($content, 3)), fn ($l) => trim($l) !== ''));

        return array_map(fn ($line) => str_getcsv(trim($line), ';'), $lines);
    }

    /** @return array<string, list<array>> */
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
            $sheets[$sheet->getName()] = $rows;
        }
        $reader->close();
        @unlink($path);

        return $sheets;
    }

    // ---------------------------------------------------------- Operasi Engine

    public function test_engine_xlsx_has_four_logsheets_with_group_labels(): void
    {
        EngineControlPanelLog::create(['recorded_date' => '2026-11-27', 'recorded_time' => '10:00', 'engine' => 'CAT_4', 'kw' => 900, 'amp_r' => 12.5]);
        EngineControlPanelLog::create(['recorded_date' => '2026-11-27', 'recorded_time' => '09:00', 'engine' => 'CAT_4', 'kw' => 800]);
        EngineControlPanelLog::create(['recorded_date' => '2026-11-26', 'recorded_time' => '09:00', 'engine' => 'CAT_4', 'kw' => 1]); // di luar filter
        AbcEngineAreaLog::create(['recorded_date' => '2026-11-27', 'recorded_time' => '09:00', 'fuel_rack_1_a' => 3.5, 'rpm' => 750]);

        $response = $this->actingAs($this->manager())->get('/monitoring-operasi-engine/export?format=xlsx&date=2026-11-27');
        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=operasi-engine_2026-11-27.xlsx');

        $sheets = $this->xlsxSheets($response->streamedContent());
        $this->assertSame(['CAT #4 Control Panel', 'CAT #4 Engine Area', 'ABC #6 Control Panel', 'ABC #6 Engine Area'], array_keys($sheets));

        $cp = $sheets['CAT #4 Control Panel'];
        $header = $cp[3]; // 3 judul + header (baris kosong dilewati reader)
        $this->assertSame(['Tanggal', 'Jam', 'KW (kW)', 'Cos φ'], array_slice($header, 0, 4));
        $this->assertContains('Generator Ampere R (A)', $header);

        $data = array_slice($cp, 4);
        $this->assertSame(['09:00', '10:00'], array_column($data, 1), 'urut jam; 26 Nov tidak ikut');
        $this->assertEquals(12.5, $data[1][array_search('Generator Ampere R (A)', $header)]);

        $abc = $sheets['ABC #6 Engine Area'];
        $this->assertContains('Fuel Rack 1 A', $abc[3]);
        $this->assertContains('RPM', $abc[3]);
        $this->assertEquals(3.5, $abc[4][array_search('Fuel Rack 1 A', $abc[3])]);
        $this->assertCount(4, $sheets['CAT #4 Engine Area'], 'tanpa data: judul + header saja');
    }

    public function test_engine_csv_range_and_section(): void
    {
        EngineAreaLog::create(['recorded_date' => '2026-11-01', 'recorded_time' => '09:00', 'engine' => 'CAT_4', 'temp_oil' => 88.5]);
        EngineAreaLog::create(['recorded_date' => '2026-11-28', 'recorded_time' => '09:00', 'engine' => 'CAT_4', 'temp_oil' => 90]);

        $response = $this->actingAs($this->manager())
            ->get('/monitoring-operasi-engine/export?format=csv&mode=range&start=2026-11-01&end=2026-11-28&section=cat_engine_area');
        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=operasi-engine_cat_engine_area_2026-11-01_2026-11-28.csv');

        $rows = $this->csv($response->streamedContent());
        $col = array_search('Temperature Oil (°C)', $rows[0]);
        $this->assertNotFalse($col);
        $this->assertSame(['88,5', '90'], [$rows[1][$col], $rows[2][$col]]);

        $this->actingAs($this->manager())
            ->getJson('/monitoring-operasi-engine/export?format=csv&mode=range&start=2026-10-28&end=2026-11-28')
            ->assertStatus(422)->assertJsonValidationErrors(['end' => 'Rentang maksimal 31 hari.']);
        $this->actingAs($this->manager())
            ->getJson('/monitoring-operasi-engine/export?format=csv&section=x')
            ->assertStatus(422)->assertJsonValidationErrors('section');
    }

    // --------------------------------------------------------- Monitoring Arus

    private function current(string $date, string $shift, string $interval, string $code, float $value): void
    {
        CurrentLogRecord::create([
            'recorded_date' => $date,
            'shift' => $shift,
            'time_interval' => $interval,
            'feeder_id' => Feeder::where('code', $code)->value('id'),
            'current_value' => $value,
            'operator_name' => 'Operator Uji',
        ]);
    }

    public function test_current_filter_mode_matches_page_matrix(): void
    {
        $this->current('2026-11-27', 'pagi', '08.30', 'WYM-02', 120.5);
        $this->current('2026-11-27', 'pagi', '09.00', 'HTU-01', 80);
        $this->current('2026-11-27', 'sore', '16.30', 'WYM-02', 999); // shift lain

        $response = $this->actingAs($this->manager())
            ->get('/monitoring-arus/export?format=csv&date=2026-11-27&shift=pagi&section=penyulang');
        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=monitoring-arus-pagi_penyulang_2026-11-27.csv');

        $rows = $this->csv($response->streamedContent());
        $feeders = Feeder::activeOrdered();
        $this->assertSame(['Tanggal', 'Shift', 'Jam', 'Wayame 2 (A)', 'Waiheru 1 (A)'], array_slice($rows[0], 0, 5));
        $this->assertCount(3 + $feeders->count() + 3, $rows[0]);

        // 16 interval shift pagi, termasuk yang kosong (sama dengan halaman)
        $this->assertCount(1 + count(CurrentMonitoringController::SHIFT_INTERVALS['pagi']), $rows);
        $this->assertSame(['27/11/2026', 'Pagi', '08.30', '120,5', ''], array_slice($rows[1], 0, 5));
        $this->assertSame('Operator Uji', $rows[1][3 + $feeders->count()]);
        $this->assertSame('80', $rows[2][3 + $feeders->search(fn ($f) => $f->code === 'HTU-01')]);
        $this->assertSame('', $rows[3][3 + $feeders->count()], 'baris kosong tanpa operator');
    }

    public function test_current_phase_sheet_uses_reductions(): void
    {
        $this->current('2026-11-27', 'malam', '00.30', 'WHR-01', 50); // reduksi R2 S5 T0

        $response = $this->actingAs($this->manager())
            ->get('/monitoring-arus/export?format=csv&date=2026-11-27&shift=malam&section=fasa');
        $rows = $this->csv($response->streamedContent());

        $r = array_search('Waiheru 1 R (A)', $rows[0]);
        $this->assertSame(['48', '45', '50'], array_slice($rows[1], $r, 3));
    }

    public function test_current_range_covers_all_shifts_chronologically(): void
    {
        $this->current('2026-11-27', 'sore', '16.30', 'WYM-02', 3);
        $this->current('2026-11-27', 'malam', '00.30', 'WYM-02', 1);
        $this->current('2026-11-27', 'pagi', '08.30', 'WYM-02', 2);

        $response = $this->actingAs($this->manager())
            ->get('/monitoring-arus/export?format=xlsx&mode=range&start=2026-11-27&end=2026-11-28');
        $response->assertHeader('content-disposition', 'attachment; filename=monitoring-arus_2026-11-27_2026-11-28.xlsx');

        $sheets = $this->xlsxSheets($response->streamedContent());
        $this->assertSame(['Beban Penyulang', 'Arus per Fasa'], array_keys($sheets));
        $this->assertSame('Monitoring Arus', explode(' — ', $sheets['Beban Penyulang'][0][0])[1]);

        $data = array_slice($sheets['Beban Penyulang'], 4);
        $this->assertCount(2 * 48, $data, '2 hari × 3 shift × 16 interval');
        $filled = array_values(array_filter($data, fn ($r) => ($r[3] ?? '') !== ''));
        $this->assertSame([['Malam', '00.30', 1], ['Pagi', '08.30', 2], ['Sore', '16.30', 3]],
            array_map(fn ($r) => [$r[1], $r[2], (int) $r[3]], $filled));
    }

    public function test_current_requires_permission_and_validates_shift(): void
    {
        $noAccess = User::create([
            'name' => 'Tanpa Akses', 'email' => 'tanpa.akses@pln.co.id', 'nip' => '0000000001',
            'role' => 'operator', 'is_active' => true, 'password' => bcrypt('rahasia-uji'),
        ]);
        $this->actingAs($noAccess)->get('/monitoring-arus/export?format=csv')->assertForbidden();
        $this->actingAs($noAccess)->get('/monitoring-operasi-engine/export?format=csv')->assertForbidden();

        $this->actingAs($this->manager())
            ->getJson('/monitoring-arus/export?format=csv&shift=subuh')
            ->assertStatus(422)->assertJsonValidationErrors('shift');
    }

    /**
     * Rentang 31 hari terisi penuh (31 × 48 interval × semua penyulang) harus selesai
     * dengan memori kecil — batas shared hosting biasanya 128 MB.
     */
    public function test_current_full_31_day_range_stays_within_memory(): void
    {
        $feederIds = Feeder::activeOrdered()->pluck('id');
        $now = now();
        $start = CarbonImmutable::parse('2026-10-29');

        for ($d = 0; $d < 31; $d++) {
            $rows = [];
            foreach (CurrentMonitoringController::SHIFT_INTERVALS as $shift => $intervals) {
                foreach ($intervals as $interval) {
                    foreach ($feederIds as $id) {
                        $rows[] = [
                            'recorded_date' => $start->addDays($d)->toDateString(), 'shift' => $shift,
                            'time_interval' => $interval, 'feeder_id' => $id, 'current_value' => 100 + $d,
                            'operator_name' => 'Operator', 'last_modified_time' => '08:00:00',
                            'last_modified_date' => '2026-11-28', 'created_at' => $now, 'updated_at' => $now,
                        ];
                    }
                }
            }
            DB::table('current_log_records')->insert($rows);
        }

        $response = $this->actingAs($this->manager())
            ->get('/monitoring-arus/export?format=xlsx&mode=range&start=2026-10-29&end=2026-11-28');

        gc_collect_cycles();
        $before = memory_get_usage();
        memory_reset_peak_usage();
        $started = microtime(true);

        $content = $response->streamedContent();

        $peakMb = (memory_get_peak_usage() - $before) / 1048576;
        $seconds = microtime(true) - $started;

        $this->assertStringStartsWith('PK', $content);
        $this->assertLessThan(32, $peakMb, sprintf('Memori tambahan %.1f MB', $peakMb));
        $this->assertLessThan(30, $seconds, sprintf('Durasi %.1f detik', $seconds));
        fwrite(STDERR, sprintf("\n[arus 31 hari] %d baris/sheet, +%.1f MB, %.1f s, %.0f KB\n",
            31 * 48, $peakMb, $seconds, strlen($content) / 1024));
    }
}
