<?php

namespace App\Exports;

use App\Exports\Contracts\Exportable;
use App\Exports\Support\ExportColumn;
use App\Exports\Support\ExportPeriod;
use App\Exports\Support\ExportSheet;
use App\Models\AbcControlPanelLog;
use App\Models\AbcEngineAreaLog;
use App\Models\EngineAreaLog;
use App\Models\EngineControlPanelLog;
use Generator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Unduh data Operasi Engine: empat logsheet (CAT #4 & ABC #6 × Control Panel & Engine Area).
 * Kolom dibangun dari definisi grup di model — sama dengan header tabel halaman.
 */
class EngineOperationExport implements Exportable
{
    public const SECTIONS = ['cat_control_panel', 'cat_engine_area', 'abc_control_panel', 'abc_engine_area'];

    public function __construct(private readonly ExportPeriod $period) {}

    public function title(): string
    {
        return 'Operasi Engine';
    }

    public function filenamePrefix(): string
    {
        return 'operasi-engine';
    }

    public function period(): ExportPeriod
    {
        return $this->period;
    }

    public function sheets(): array
    {
        $catEngineArea = collect(EngineAreaLog::FIXED_FIELDS)
            ->map(fn ($field, $key) => [$key, $this->label([$field['label']], $field['unit'])])
            ->merge(collect(EngineAreaLog::CHOICE_GROUPS)->flatMap(fn ($group) => collect($group['options'])
                ->map(fn ($label, $key) => [$key, $this->label([$group['label'], $label], $group['unit'])])))
            ->values()
            ->all();

        return [
            $this->sheet('cat_control_panel', 'CAT #4 Control Panel', $this->fromGroups(EngineControlPanelLog::FIELD_GROUPS),
                EngineControlPanelLog::query()->where('engine', 'CAT_4')),
            $this->sheet('cat_engine_area', 'CAT #4 Engine Area', $catEngineArea,
                EngineAreaLog::query()->where('engine', 'CAT_4')),
            $this->sheet('abc_control_panel', 'ABC #6 Control Panel', $this->fromGroups(AbcControlPanelLog::groups()),
                AbcControlPanelLog::query()),
            $this->sheet('abc_engine_area', 'ABC #6 Engine Area', $this->fromGroups(AbcEngineAreaLog::groups()),
                AbcEngineAreaLog::query()),
        ];
    }

    /** @param  list<array{0: string, 1: string}>  $fields  [kolom db, label header] */
    private function sheet(string $key, string $name, array $fields, Builder $query): ExportSheet
    {
        $columns = [
            ExportColumn::date('Tanggal'),
            ExportColumn::time('Jam'),
            ...array_map(fn ($field) => ExportColumn::decimal($field[1], 2, max(12, min(28, mb_strlen($field[1]) + 2))), $fields),
            ExportColumn::text('Operator', 20),
            ExportColumn::date('Terakhir Diubah (Tgl)', 14),
            ExportColumn::time('Terakhir Diubah (Jam)', 12),
        ];

        return new ExportSheet($key, $name, $columns, $this->rows($query, array_column($fields, 0)));
    }

    private function rows(Builder $query, array $keys): Generator
    {
        $query
            ->whereBetween('recorded_date', [$this->period->start->toDateString(), $this->period->end->toDateString()])
            ->orderBy('recorded_date')
            ->orderBy('recorded_time')
            ->orderBy('id');

        foreach ($query->lazy(500) as $log) {
            yield [
                $log->recorded_date,
                $log->recorded_time,
                ...array_map(fn ($key) => $log->{$key}, $keys),
                $log->operator_name,
                $log->last_modified_date,
                $log->last_modified_time,
            ];
        }
    }

    /**
     * Grup [label, unit, section?, fields] → [[kolom, label]], mis. "Generator Ampere R (A)",
     * "Fuel Rack 1 A", "KW (kW)". Bagian label yang sama tidak diulang.
     */
    private function fromGroups(array $groups): array
    {
        $fields = [];
        foreach ($groups as $group) {
            foreach ($group['fields'] as $key => $label) {
                $fields[] = [$key, $this->label([$group['section'] ?? null, $group['label'], $label], $group['unit'] ?? '')];
            }
        }

        return $fields;
    }

    private function label(array $parts, string $unit): string
    {
        $parts = array_values(array_unique(array_filter($parts, fn ($part) => $part !== null && $part !== '')));
        $label = implode(' ', $parts);

        return $unit !== '' ? "{$label} ({$unit})" : $label;
    }
}
