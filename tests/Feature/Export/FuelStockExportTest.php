<?php

namespace Tests\Feature\Export;

use App\Models\FuelStock;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\TestCase;

class FuelStockExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(UserSeeder::class);
        Carbon::setTestNow('2026-11-28 09:00:00');
        CarbonImmutable::setTestNow('2026-11-28 09:00:00');

        // Oktober (di luar filter November) + dua hari November
        $this->fuel('2026-10-31', 900);
        $this->fuel('2026-11-01', 1500);   // HOP 15 → Aman
        $this->fuel('2026-11-02', 400);    // HOP 4  → Kritis
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function fuel(string $date, float $mainTank): void
    {
        FuelStock::create([
            'recorded_date' => $date,
            'daily_consumption' => 95.5,
            'main_tank' => $mainTank,
            'death_stock' => 0,
            'unloading' => 0,
            'estimated_daily_consumption' => 100,
            'operator_name' => 'Operator Uji',
        ]);
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** @return list<string> baris CSV tanpa BOM */
    private function csvLines(string $content): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", substr($content, 3)))));
    }

    public function test_csv_follows_month_filter(): void
    {
        $response = $this->actingAs($this->user('manager@pln.co.id'))
            ->get('/monitoring-bbm/export?format=csv&month=2026-11');

        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=monitoring-bbm_2026-11.csv');

        $lines = $this->csvLines($response->streamedContent());
        $this->assertCount(3, $lines, 'header + 2 hari November (31 Okt tidak ikut)');
        $this->assertStringStartsWith('Tanggal;"Pemakaian Hari Ini (L)";"Main Tank (L)"', $lines[0]);
        $this->assertStringStartsWith('01/11/2026;95,5;1500;1500;0;0;1500;100;15;Aman;"Operator Uji";28/11/2026;09:00', $lines[1]);
        $this->assertStringContainsString(';4;Kritis;', $lines[2]);
    }

    public function test_xlsx_range_covers_multiple_months(): void
    {
        $response = $this->actingAs($this->user('manager@pln.co.id'))
            ->get('/monitoring-bbm/export?format=xlsx&mode=range&start=2026-10&end=2026-11');

        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=monitoring-bbm_2026-10_2026-11.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'bbm');
        file_put_contents($path, $response->streamedContent());
        $reader = new XlsxReader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $this->assertSame('Stok BBM', $sheet->getName());
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($path);

        $this->assertSame('Periode: Oktober 2026 – November 2026', $rows[1][0]);
        // Judul(3) + header(1) + 3 data — reader melewati baris kosong.
        $data = array_slice($rows, 4);
        $this->assertCount(3, $data);
        $this->assertSame(['2026-10-31', '2026-11-01', '2026-11-02'], array_map(fn ($r) => $r[0]->format('Y-m-d'), $data));
        $this->assertEquals(1500, $data[1][2]);
    }

    public function test_requires_view_permission(): void
    {
        $this->actingAs($this->user('tl.pemeliharaan@pln.co.id'))
            ->get('/monitoring-bbm/export?format=csv')
            ->assertForbidden();

        auth()->logout();
        $this->get('/monitoring-bbm/export?format=csv')->assertRedirect('/login');
    }

    public function test_range_over_limit_is_rejected(): void
    {
        $this->actingAs($this->user('manager@pln.co.id'))
            ->getJson('/monitoring-bbm/export?format=xlsx&mode=range&start=2025-11&end=2026-11')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end' => 'Rentang maksimal 12 bulan.']);
    }

    public function test_page_still_shows_month_rows_via_shared_scope(): void
    {
        $this->actingAs($this->user('manager@pln.co.id'))
            ->get('/monitoring-bbm?month=2026-11')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('logs', 2)->where('logs.0.recorded_date', fn ($d) => str_starts_with((string) $d, '2026-11-01')));
    }
}
