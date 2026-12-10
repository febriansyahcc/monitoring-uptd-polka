<?php

namespace Tests\Feature;

use App\Models\KwhEngineLog;
use App\Models\KwhFeederLog;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\FeederSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Dashboard kWh: kartu membedakan belum input / stand awal / Akhir kosong / terhitung,
 * dan kelengkapan input engine dihitung dari kolom stand Akhir.
 */
class DashboardKwhStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([FeederSeeder::class, UserSeeder::class]);
        Carbon::setTestNow(Carbon::parse('2026-12-07 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@pln.co.id')->firstOrFail();
    }

    private function kwhProgress(Assert $page): array
    {
        return collect($page->toArray()['props']['inputProgress']['items'])->firstWhere('module', 'kwh');
    }

    public function test_first_stand_akhir_is_baseline_not_missing_input(): void
    {
        // Kasus klien: CAT #4 pertama kali diisi Akhir pada 25/10, engine lain hanya kWh PS
        KwhEngineLog::create(['recorded_date' => '2026-10-25', 'engine' => 'CAT_4', 'stand_akhir' => 24382.14]);
        KwhEngineLog::create(['recorded_date' => '2026-10-25', 'engine' => 'CAT_5', 'stand_kwh_ps' => 1846.83]);

        $this->actingAs($this->admin())
            ->get('/?date=2026-10-25')
            ->assertInertia(function (Assert $page) {
                $page->where('kpi.kwh.has_data', false)
                    ->where('kpi.kwh.engines.total', 4)
                    ->where('kpi.kwh.engines.counted', 0)
                    ->where('kpi.kwh.engines.baseline', 1)
                    ->where('kpi.kwh.engines.no_akhir', 1)
                    ->where('kwhTrend', []);

                $kwh = $this->kwhProgress($page);
                // CAT #5 tanpa Akhir tidak dihitung terisi
                $this->assertSame(1, $kwh['filled']);
                $this->assertSame(['Engine', 1, 4], [$kwh['breakdown'][0]['label'], $kwh['breakdown'][0]['filled'], $kwh['breakdown'][0]['total']]);
                $this->assertSame('1 engine belum isi stand Akhir', $kwh['warning']);
                $this->assertStringContainsString('tab=engine&input=2026-10-25', $kwh['href']);
            });
    }

    public function test_second_reading_counts_production(): void
    {
        KwhEngineLog::create(['recorded_date' => '2026-10-25', 'engine' => 'CAT_4', 'stand_akhir' => 24382.14]);
        KwhEngineLog::create(['recorded_date' => '2026-10-26', 'engine' => 'CAT_4', 'stand_akhir' => 25000]);
        KwhFeederLog::create(['recorded_date' => '2026-10-26', 'feeder' => array_key_first(KwhFeederLog::FEEDERS), 'pm800_ex' => 10]);

        $this->actingAs($this->admin())
            ->get('/?date=2026-10-26')
            ->assertInertia(function (Assert $page) {
                $page->where('kpi.kwh.has_data', true)
                    ->where('kpi.kwh.today_total', fn ($v) => abs($v - 617.86) < 0.001)
                    ->where('kpi.kwh.engines.counted', 1)
                    ->where('kpi.kwh.engines.baseline', 0)
                    ->has('kwhTrend', 1)
                    ->where('kwhTrend.0.kwh_total', fn ($v) => abs($v - 617.86) < 0.001)
                    ->where('kwhTrend.0.kwh_ps', null);

                $kwh = $this->kwhProgress($page);
                $this->assertSame(2, $kwh['filled']);
                $this->assertNull($kwh['warning']);
            });
    }

    public function test_empty_date_points_to_last_production(): void
    {
        KwhEngineLog::create(['recorded_date' => '2026-10-25', 'engine' => 'CAT_4', 'stand_akhir' => 100]);
        KwhEngineLog::create(['recorded_date' => '2026-10-26', 'engine' => 'CAT_4', 'stand_akhir' => 150]);

        $this->actingAs($this->admin())
            ->get('/?date=2026-10-30')
            ->assertInertia(fn (Assert $page) => $page
                ->where('kpi.kwh.has_data', false)
                ->where('kpi.kwh.engines.baseline', 0)
                ->where('kpi.kwh.last_production.date', '2026-10-26')
                ->where('kpi.kwh.last_production.total', 50));
    }
}
