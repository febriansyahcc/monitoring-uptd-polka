<?php

namespace Tests\Feature\Export;

use App\Http\Requests\ExportRequest;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Validasi periode lewat route uji (tanpa DB/auth) yang memantulkan hasil
 * ExportRequest sebagai JSON.
 */
class ExportRequestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-28 09:00:00');
        CarbonImmutable::setTestNow('2026-11-28 09:00:00');

        Route::get('/_test/export/daily', fn (ExportRequest $r) => $this->describe($r, $r->dailyPeriod(31)));
        Route::get('/_test/export/monthly', fn (ExportRequest $r) => $this->describe($r, $r->monthlyPeriod(12)));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function describe(ExportRequest $r, $period): array
    {
        return [
            'format' => $r->fileFormat(),
            'section' => $r->section(),
            'start' => $period->start->format('Y-m-d H:i:s'),
            'end' => $period->end->format('Y-m-d H:i:s'),
            'slug' => $period->slug(),
        ];
    }

    public function test_filter_mode_defaults_to_today_and_current_month(): void
    {
        $this->getJson('/_test/export/daily?format=xlsx')
            ->assertOk()
            ->assertJson(['format' => 'xlsx', 'start' => '2026-11-28 00:00:00', 'end' => '2026-11-28 23:59:59']);

        $this->getJson('/_test/export/monthly?format=csv&section=engine')
            ->assertOk()
            ->assertJson(['section' => 'engine', 'start' => '2026-11-01 00:00:00', 'end' => '2026-11-30 23:59:59', 'slug' => '2026-11']);
    }

    public function test_filter_mode_uses_page_filter(): void
    {
        $this->getJson('/_test/export/daily?format=csv&date=2026-10-05')
            ->assertOk()->assertJson(['slug' => '2026-10-05']);

        $this->getJson('/_test/export/monthly?format=csv&month=2026-02')
            ->assertOk()->assertJson(['end' => '2026-02-28 23:59:59']);
    }

    public function test_format_is_required_and_restricted(): void
    {
        $this->getJson('/_test/export/daily')->assertStatus(422)->assertJsonValidationErrors('format');
        $this->getJson('/_test/export/daily?format=pdf')->assertStatus(422)->assertJsonValidationErrors('format');
        $this->getJson('/_test/export/daily?format=csv&date=28-11-2026')->assertStatus(422)->assertJsonValidationErrors('date');
    }

    public function test_daily_range_inclusive_and_limited_to_31_days(): void
    {
        $this->getJson('/_test/export/daily?format=xlsx&mode=range&start=2026-10-29&end=2026-11-28')
            ->assertOk()
            ->assertJson(['start' => '2026-10-29 00:00:00', 'end' => '2026-11-28 23:59:59', 'slug' => '2026-10-29_2026-11-28']);

        $this->getJson('/_test/export/daily?format=xlsx&mode=range&start=2026-10-28&end=2026-11-28')
            ->assertStatus(422)->assertJsonValidationErrors(['end' => 'Rentang maksimal 31 hari.']);
    }

    public function test_daily_range_rejects_invalid_input(): void
    {
        $base = '/_test/export/daily?format=xlsx&mode=range';

        $this->getJson($base.'&end=2026-11-10')->assertStatus(422)->assertJsonValidationErrors('start');
        $this->getJson($base.'&start=2026-11-10')->assertStatus(422)->assertJsonValidationErrors('end');
        $this->getJson($base.'&start=2026-02-30&end=2026-03-02')->assertStatus(422)->assertJsonValidationErrors('start');
        $this->getJson($base.'&start=2026-11-10&end=2026-11-09')->assertStatus(422)->assertJsonValidationErrors('end');
        $this->getJson($base.'&start=2026-11-20&end=2026-11-29')
            ->assertStatus(422)->assertJsonValidationErrors(['end' => 'Tanggal akhir tidak boleh melewati hari ini.']);
    }

    public function test_monthly_range_limited_to_12_months(): void
    {
        $base = '/_test/export/monthly?format=csv&mode=range';

        $this->getJson($base.'&start=2025-12&end=2026-11')
            ->assertOk()->assertJson(['start' => '2025-12-01 00:00:00', 'end' => '2026-11-30 23:59:59']);

        $this->getJson($base.'&start=2025-11&end=2026-11')
            ->assertStatus(422)->assertJsonValidationErrors(['end' => 'Rentang maksimal 12 bulan.']);

        $this->getJson($base.'&start=2026-11&end=2026-12')
            ->assertStatus(422)->assertJsonValidationErrors(['end' => 'Bulan akhir tidak boleh melewati bulan ini.']);

        $this->getJson($base.'&start=2026-13&end=2026-11')->assertStatus(422)->assertJsonValidationErrors('start');
    }
}
