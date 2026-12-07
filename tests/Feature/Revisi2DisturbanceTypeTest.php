<?php

namespace Tests\Feature;

use App\Models\OperationalDisturbance;
use App\Models\User;
use Database\Seeders\FeederSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * REVISI 2: jenis gangguan hanya Trip Penyulang, Trip Engine, Lain-lain.
 */
class Revisi2DisturbanceTypeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([FeederSeeder::class, UserSeeder::class]);
    }

    private function payload(string $type): array
    {
        return [
            'event_date' => '2026-12-07',
            'event_time' => '10:00',
            'disturbance_type' => $type,
            'status' => 'Selesai',
        ];
    }

    public function test_new_types_are_accepted(): void
    {
        $admin = User::where('email', 'admin@pln.co.id')->firstOrFail();

        foreach (['Trip Penyulang', 'Trip Engine', 'Lain-lain'] as $type) {
            $this->actingAs($admin)->post('/monitoring-gangguan', $this->payload($type))->assertSessionHasNoErrors();
        }

        $this->assertSame(3, OperationalDisturbance::count());
    }

    public function test_old_types_are_rejected(): void
    {
        $admin = User::where('email', 'admin@pln.co.id')->firstOrFail();

        $this->actingAs($admin)
            ->post('/monitoring-gangguan', $this->payload('Pohon Tumbang'))
            ->assertSessionHasErrors('disturbance_type');
    }

    public function test_page_offers_only_new_types(): void
    {
        $admin = User::where('email', 'admin@pln.co.id')->firstOrFail();

        $this->actingAs($admin)->get('/monitoring-gangguan')->assertInertia(fn ($page) => $page
            ->where('disturbanceTypes', ['Trip Penyulang', 'Trip Engine', 'Lain-lain'])
        );
    }

    public function test_migration_maps_old_types(): void
    {
        $migration = require database_path('migrations/2026_12_07_000001_simplify_disturbance_types.php');

        $base = ['event_date' => '2026-11-01', 'event_time' => '08:00', 'status' => 'Selesai'];
        $trip = OperationalDisturbance::create($base + ['disturbance_type' => 'Trip Feeder', 'description' => 'OCR']);
        $tree = OperationalDisturbance::create($base + ['disturbance_type' => 'Pohon Tumbang', 'description' => 'Km 4']);
        $empty = OperationalDisturbance::create($base + ['disturbance_type' => 'Sambaran Petir', 'description' => null]);

        $migration->up();

        $this->assertSame(['Trip Penyulang', 'OCR'], [$trip->fresh()->disturbance_type, $trip->fresh()->description]);
        $this->assertSame(['Lain-lain', 'Pohon Tumbang: Km 4'], [$tree->fresh()->disturbance_type, $tree->fresh()->description]);
        $this->assertSame(['Lain-lain', 'Sambaran Petir'], [$empty->fresh()->disturbance_type, $empty->fresh()->description]);
    }
}
