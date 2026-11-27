<?php

namespace App\Exports;

use App\Exports\Contracts\Exportable;
use App\Exports\Support\ExportColumn;
use App\Exports\Support\ExportPeriod;
use App\Exports\Support\ExportSheet;
use App\Models\FuelStock;
use App\Support\Status;
use Generator;

/**
 * Unduh data Monitoring Stok BBM: satu baris per tanggal, kolom sama dengan tabel halaman.
 */
class FuelStockExport implements Exportable
{
    private const STATUS_LABELS = [
        Status::OK => 'Aman',
        Status::WARNING => 'Waspada',
        Status::CRITICAL => 'Kritis',
    ];

    public function __construct(private readonly ExportPeriod $period) {}

    public function title(): string
    {
        return 'Monitoring Stok BBM';
    }

    public function filenamePrefix(): string
    {
        return 'monitoring-bbm';
    }

    public function period(): ExportPeriod
    {
        return $this->period;
    }

    public function sheets(): array
    {
        return [
            new ExportSheet('stok', 'Stok BBM', [
                ExportColumn::date('Tanggal'),
                ExportColumn::decimal('Pemakaian Hari Ini (L)'),
                ExportColumn::decimal('Main Tank (L)'),
                ExportColumn::decimal('Total Gross (L)'),
                ExportColumn::decimal('Death Stock (L)'),
                ExportColumn::decimal('Unloading (L)'),
                ExportColumn::decimal('Netto (L)'),
                ExportColumn::decimal('Estimasi Harian (L)'),
                ExportColumn::decimal('HOP (hari)'),
                ExportColumn::text('Status HOP', 12),
                ExportColumn::text('Operator', 20),
                ExportColumn::date('Terakhir Diubah (Tgl)', 14),
                ExportColumn::time('Terakhir Diubah (Jam)', 12),
            ], $this->rows()),
        ];
    }

    private function rows(): Generator
    {
        // lazy(): diambil per potongan, bukan seluruh periode sekaligus.
        foreach (FuelStock::inPeriod($this->period->start, $this->period->end)->lazy(500) as $log) {
            $days = (float) $log->days_of_supply;

            yield [
                $log->recorded_date,
                $log->daily_consumption,
                $log->main_tank,
                $log->total_gross,
                $log->death_stock,
                $log->unloading,
                $log->netto_stock,
                $log->estimated_daily_consumption,
                $days,
                self::STATUS_LABELS[Status::fuel(true, $days)],
                $log->operator_name,
                $log->last_modified_date,
                $log->last_modified_time,
            ];
        }
    }
}
