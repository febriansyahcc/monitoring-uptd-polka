<?php

namespace App\Support;

use App\Http\Controllers\CurrentMonitoringController;
use Illuminate\Support\Collection;

/**
 * Arus tiap fasa (R/S/T) = arus penyulang dikurangi angka reduksi per fasa
 * (CurrentMonitoringController::PHASE_REDUCTIONS). Dipakai halaman & unduhan.
 */
final class PhaseCurrent
{
    public const PHASES = ['R', 'S', 'T'];

    /**
     * Penyulang yang punya konfigurasi fasa, urut sesuai konfigurasi.
     *
     * @param  Collection  $feeders  feeder aktif (id, code, …)
     * @return Collection<int, array{id: int, label: string, reductions: array{R: float, S: float, T: float}}>
     */
    public static function feeders(Collection $feeders): Collection
    {
        return collect(CurrentMonitoringController::PHASE_REDUCTIONS)
            ->map(function ($config, $code) use ($feeders) {
                $feeder = $feeders->firstWhere('code', $code);

                return $feeder ? [
                    'id' => $feeder->id,
                    'label' => $config['label'],
                    'reductions' => ['R' => $config['R'], 'S' => $config['S'], 'T' => $config['T']],
                ] : null;
            })
            ->filter()
            ->values();
    }

    /** @return array{R: ?float, S: ?float, T: ?float} */
    public static function values(mixed $current, array $reductions): array
    {
        return collect($reductions)
            ->map(fn ($reduction) => $current === null ? null : round(floatval($current) - $reduction, 2))
            ->all();
    }
}
