<?php

namespace App\Exports;

use App\Exports\Contracts\Exportable;
use App\Exports\Support\ExportColumn;
use App\Exports\Support\ExportPeriod;
use App\Exports\Support\ExportSheet;
use App\Models\KwhEngineLog;
use App\Models\KwhFeederLog;
use Generator;

/**
 * Unduh data kWh Produksi: tiga bagian sesuai tab halaman.
 * Kunci bagian = kunci tab di halaman (engine, penyulang, ps_total).
 */
class KwhProductionExport implements Exportable
{
    public const SECTIONS = ['engine', 'penyulang', 'ps_total'];

    public function __construct(private readonly ExportPeriod $period) {}

    public function title(): string
    {
        return 'kWh Produksi';
    }

    public function filenamePrefix(): string
    {
        return 'kwh-produksi';
    }

    public function period(): ExportPeriod
    {
        return $this->period;
    }

    public function sheets(): array
    {
        $audit = [
            ExportColumn::text('Operator', 20),
            ExportColumn::date('Terakhir Diubah (Tgl)', 14),
            ExportColumn::time('Terakhir Diubah (Jam)', 12),
        ];

        return [
            new ExportSheet('engine', 'Engine', [
                ExportColumn::date('Tanggal'),
                ExportColumn::text('Engine', 10),
                ExportColumn::decimal('Stand Akhir kWh Produksi'),
                ExportColumn::decimal('Stand EDMI MK10'),
                ExportColumn::decimal('Stand Akhir kWh PS'),
                ExportColumn::decimal('Flowmeter In'),
                ExportColumn::decimal('Flowmeter Out'),
                ExportColumn::decimal('Produksi (kWh)'),
                ...$audit,
            ], $this->engineRows()),

            new ExportSheet('penyulang', 'Penyulang', [
                ExportColumn::date('Tanggal'),
                ExportColumn::text('Penyulang', 22),
                ExportColumn::decimal('PM 800 - EX'),
                ExportColumn::decimal('PM 800 - IM'),
                ExportColumn::decimal('EDMI MK10 - EX'),
                ExportColumn::decimal('EDMI MK10 - IM'),
                ...$audit,
            ], $this->feederRows()),

            new ExportSheet('ps_total', 'PS Total', [
                ExportColumn::date('Tanggal'),
                ExportColumn::text('Penyulang', 22),
                ExportColumn::decimal('kWh PS'),
                ExportColumn::decimal('kWh Digital'),
                ExportColumn::decimal('PS Total (kWh)'),
                ...$audit,
            ], $this->psRows()),
        ];
    }

    private function engineRows(): Generator
    {
        // withProduction butuh stand akhir sebelumnya per engine, jadi dimuat sekaligus
        // (maks. 12 bulan × 4 engine ≈ 1.500 baris — kecil).
        $logs = KwhEngineLog::withProduction($this->period->start, $this->period->end)
            ->sortBy([['recorded_date', 'asc'], ['engine', 'asc']]);

        foreach ($logs as $log) {
            yield [
                $log->recorded_date,
                KwhEngineLog::ENGINES[$log->engine] ?? $log->engine,
                $log->stand_akhir,
                $log->stand_edmi_mk10,
                $log->stand_kwh_ps,
                $log->flowmeter_in,
                $log->flowmeter_out,
                $log->produksi,
                ...$this->audit($log),
            ];
        }
    }

    private function feederRows(): Generator
    {
        foreach ($this->feederLogs() as $log) {
            if (! $log->hasStand()) {
                continue;
            }

            yield [
                $log->recorded_date,
                KwhFeederLog::FEEDERS[$log->feeder] ?? $log->feeder,
                $log->pm800_ex,
                $log->pm800_im,
                $log->edmi_mk10_ex,
                $log->edmi_mk10_im,
                ...$this->audit($log),
            ];
        }
    }

    private function psRows(): Generator
    {
        foreach ($this->feederLogs() as $log) {
            if (! $log->hasPs()) {
                continue;
            }

            yield [
                $log->recorded_date,
                KwhFeederLog::FEEDERS[$log->feeder] ?? $log->feeder,
                $log->kwh_ps,
                $log->kwh_digital,
                $log->ps_total,
                ...$this->audit($log),
            ];
        }
    }

    private function feederLogs(): iterable
    {
        return KwhFeederLog::inPeriod($this->period->start, $this->period->end)->lazy(500);
    }

    private function audit($log): array
    {
        return [$log->operator_name, $log->last_modified_date, $log->last_modified_time];
    }
}
