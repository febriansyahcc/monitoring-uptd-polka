<?php

namespace App\Exports;

use App\Exports\Contracts\Exportable;
use App\Exports\Support\ExportColumn;
use App\Exports\Support\ExportPeriod;
use App\Exports\Support\ExportSheet;
use App\Http\Controllers\CurrentMonitoringController;
use App\Models\CurrentLogRecord;
use App\Models\Feeder;
use App\Support\PhaseCurrent;
use Generator;
use Illuminate\Support\Collection;

/**
 * Unduh data Monitoring Arus: satu baris per tanggal + shift + jam (interval 30 menit),
 * satu kolom per penyulang aktif — sama dengan matriks di halaman.
 *
 * Mode filter: satu tanggal + satu shift. Mode rentang: semua shift tiap tanggal,
 * urut kronologis dalam sehari (malam 00–08, pagi 08–16, sore 16–24).
 * Data dibaca per tanggal agar memori tetap kecil untuk rentang 31 hari.
 */
class CurrentMonitoringExport implements Exportable
{
    public const SECTIONS = ['penyulang', 'fasa'];

    private const SHIFT_ORDER = ['malam', 'pagi', 'sore'];

    private const SHIFT_LABELS = ['pagi' => 'Pagi', 'sore' => 'Sore', 'malam' => 'Malam'];

    private ?Collection $feeders = null;

    public function __construct(
        private readonly ExportPeriod $period,
        private readonly ?string $shift = null,
    ) {}

    public function title(): string
    {
        return 'Monitoring Arus'.($this->shift ? ' – Shift '.self::SHIFT_LABELS[$this->shift] : '');
    }

    public function filenamePrefix(): string
    {
        return 'monitoring-arus'.($this->shift ? '-'.$this->shift : '');
    }

    public function period(): ExportPeriod
    {
        return $this->period;
    }

    public function sheets(): array
    {
        $feeders = $this->feeders();
        $phaseFeeders = PhaseCurrent::feeders($feeders);

        $lead = [ExportColumn::date('Tanggal'), ExportColumn::text('Shift', 8), ExportColumn::text('Jam', 8)];
        $audit = [
            ExportColumn::text('Operator', 20),
            ExportColumn::date('Terakhir Diubah (Tgl)', 14),
            ExportColumn::time('Terakhir Diubah (Jam)', 12),
        ];

        $feederColumns = $feeders
            ->map(fn ($feeder) => ExportColumn::decimal("{$feeder->name} (A)"))
            ->all();

        $phaseColumns = $phaseFeeders
            ->flatMap(fn ($feeder) => array_map(
                fn ($phase) => ExportColumn::decimal("{$feeder['label']} {$phase} (A)"),
                PhaseCurrent::PHASES
            ))
            ->all();

        return [
            new ExportSheet('penyulang', 'Beban Penyulang', [...$lead, ...$feederColumns, ...$audit], $this->feederRows()),
            new ExportSheet('fasa', 'Arus per Fasa', [...$lead, ...$phaseColumns, ...$audit], $this->phaseRows($phaseFeeders)),
        ];
    }

    private function feederRows(): Generator
    {
        foreach ($this->intervalRows() as [$date, $shift, $interval, $records]) {
            yield [
                $date,
                self::SHIFT_LABELS[$shift],
                $interval,
                ...$this->feeders()->map(fn ($feeder) => $records[$feeder->id]?->current_value ?? null)->all(),
                ...$this->audit($records),
            ];
        }
    }

    private function phaseRows(Collection $phaseFeeders): Generator
    {
        foreach ($this->intervalRows() as [$date, $shift, $interval, $records]) {
            $values = [];
            foreach ($phaseFeeders as $feeder) {
                $current = $records[$feeder['id']]?->current_value ?? null;
                array_push($values, ...array_values(PhaseCurrent::values($current, $feeder['reductions'])));
            }

            yield [$date, self::SHIFT_LABELS[$shift], $interval, ...$values, ...$this->audit($records)];
        }
    }

    /**
     * @return Generator<array{0: string, 1: string, 2: string, 3: array<int, ?CurrentLogRecord>}>
     *   [tanggal, shift, interval, catatan per feeder_id]
     */
    private function intervalRows(): Generator
    {
        $shifts = $this->shift ? [$this->shift] : self::SHIFT_ORDER;

        for ($day = $this->period->start; $day->lessThanOrEqualTo($this->period->end); $day = $day->addDay()) {
            $date = $day->toDateString();

            $byKey = [];
            foreach (CurrentLogRecord::forDate($date, $this->shift)->get() as $log) {
                $byKey[$log->shift][$log->time_interval][$log->feeder_id] = $log;
            }

            foreach ($shifts as $shift) {
                foreach (CurrentMonitoringController::SHIFT_INTERVALS[$shift] as $interval) {
                    $records = [];
                    foreach ($this->feeders() as $feeder) {
                        $records[$feeder->id] = $byKey[$shift][$interval][$feeder->id] ?? null;
                    }

                    yield [$date, $shift, $interval, $records];
                }
            }
        }
    }

    /** Operator & waktu ubah: catatan pertama yang terisi di baris itu (sama dengan halaman). */
    private function audit(array $records): array
    {
        $operator = null;
        $modified = null;
        foreach ($records as $record) {
            if (! $record) {
                continue;
            }
            $operator ??= $record->operator_name ?: null;
            if ($modified === null && $record->last_modified_time) {
                $modified = $record;
            }
        }

        return [$operator, $modified?->last_modified_date, $modified?->last_modified_time];
    }

    private function feeders(): Collection
    {
        return $this->feeders ??= Feeder::activeOrdered();
    }
}
