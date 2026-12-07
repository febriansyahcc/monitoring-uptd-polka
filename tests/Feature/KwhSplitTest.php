<?php

namespace Tests\Feature;

use App\Models\KwhFeederLog;
use App\Models\KwhPsLog;
use App\Models\User;
use Database\Seeders\FeederSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Monitoring kWh Produksi: ENGINE, PENYULANG (stand akhir per penyulang) dan
 * PS TOTAL (REVISI 2: satu catatan per tanggal, tanpa penyulang, PS Total diisi manual).
 */
class KwhSplitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([FeederSeeder::class, UserSeeder::class]);
        $this->admin = User::where('email', 'admin@pln.co.id')->firstOrFail();
        $this->date = now()->format('Y-m-d');
    }

    private function stand(array $overrides = []): array
    {
        return array_merge(['recorded_date' => $this->date, 'feeder' => 'GALALA_1', 'pm800_ex' => 1681.76], $overrides);
    }

    private function ps(array $overrides = []): array
    {
        return array_merge(['recorded_date' => $this->date, 'kwh_ps' => 10, 'kwh_digital' => 5, 'ps_total' => 16], $overrides);
    }

    public function test_ps_total_is_saved_per_date_without_feeder_and_not_auto_calculated(): void
    {
        $this->actingAs($this->admin)->post('/monitoring-kwh/ps-total', $this->ps())->assertSessionHasNoErrors();

        $log = KwhPsLog::sole();
        $this->assertEquals(10, $log->kwh_ps);
        $this->assertEquals(5, $log->kwh_digital);
        $this->assertEquals(16, $log->ps_total, 'PS Total = nilai yang diketik, bukan kWh PS + kWh Digital');

        // Simpan ulang tanggal yang sama = perbarui, bukan baris baru
        $this->actingAs($this->admin)->post('/monitoring-kwh/ps-total', $this->ps(['ps_total' => 20, 'kwh_digital' => null]));
        $log = KwhPsLog::sole();
        $this->assertEquals(20, $log->ps_total);
        $this->assertNull($log->kwh_digital);
        $this->assertSame(0, KwhFeederLog::count());
    }

    public function test_page_lists_feeder_stands_and_daily_ps_separately(): void
    {
        $this->actingAs($this->admin)->post('/monitoring-kwh/penyulang', $this->stand());
        $this->actingAs($this->admin)->post('/monitoring-kwh/ps-total', $this->ps());

        $this->actingAs($this->admin)->get('/monitoring-kwh')
            ->assertInertia(fn ($page) => $page
                ->has('feederLogs', 1)->where('feederLogs.0.feeder', 'GALALA_1')
                ->has('psLogs', 1)->where('psLogs.0.ps_total', 16)->missing('psLogs.0.feeder')
                ->where('summary.feederDays', 1)->where('summary.psDays', 1)->where('summary.totalPsTotal', 16));
    }

    public function test_each_form_requires_something_to_save(): void
    {
        $this->actingAs($this->admin)->post('/monitoring-kwh/penyulang', $this->stand(['pm800_ex' => null]))
            ->assertSessionHasErrors('pm800_ex');
        $this->actingAs($this->admin)->post('/monitoring-kwh/ps-total', $this->ps(['kwh_ps' => null, 'kwh_digital' => null, 'ps_total' => null]))
            ->assertSessionHasErrors('ps_total');

        $this->assertSame(0, KwhFeederLog::count());
        $this->assertSame(0, KwhPsLog::count());
    }

    public function test_deleting_feeder_and_ps_rows(): void
    {
        $this->actingAs($this->admin)->post('/monitoring-kwh/penyulang', $this->stand());
        $this->actingAs($this->admin)->post('/monitoring-kwh/ps-total', $this->ps());

        $this->actingAs($this->admin)->delete('/monitoring-kwh/ps-total/' . KwhPsLog::sole()->id);
        $this->assertSame(0, KwhPsLog::count());
        $this->assertSame(1, KwhFeederLog::count());

        $this->actingAs($this->admin)->delete('/monitoring-kwh/penyulang/' . KwhFeederLog::sole()->id);
        $this->assertSame(0, KwhFeederLog::count());
    }
}
