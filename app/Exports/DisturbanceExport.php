<?php

namespace App\Exports;

use App\Exports\Contracts\Exportable;
use App\Exports\Support\ExportColumn;
use App\Exports\Support\ExportPeriod;
use App\Exports\Support\ExportSheet;
use App\Models\OperationalDisturbance;
use Generator;

/**
 * Unduh data Monitoring Gangguan: satu baris per kejadian, urut kronologis.
 */
class DisturbanceExport implements Exportable
{
    public function __construct(private readonly ExportPeriod $period) {}

    public function title(): string
    {
        return 'Monitoring Gangguan';
    }

    public function filenamePrefix(): string
    {
        return 'monitoring-gangguan';
    }

    public function period(): ExportPeriod
    {
        return $this->period;
    }

    public function sheets(): array
    {
        return [
            new ExportSheet('gangguan', 'Gangguan', [
                ExportColumn::date('Tanggal'),
                ExportColumn::time('Jam'),
                ExportColumn::text('Jenis Gangguan', 24),
                ExportColumn::text('Status Penanganan', 18),
                ExportColumn::text('Keterangan', 50),
                ExportColumn::text('Operator', 20),
                ExportColumn::date('Terakhir Diubah (Tgl)', 14),
                ExportColumn::time('Terakhir Diubah (Jam)', 12),
            ], $this->rows()),
        ];
    }

    private function rows(): Generator
    {
        $query = OperationalDisturbance::inPeriod($this->period->start, $this->period->end, 'asc');

        foreach ($query->lazy(500) as $record) {
            yield [
                $record->event_date,
                $record->event_time,
                $record->disturbance_type,
                $record->status,
                $record->description,
                $record->operator_name,
                $record->last_modified_date,
                $record->last_modified_time,
            ];
        }
    }
}
