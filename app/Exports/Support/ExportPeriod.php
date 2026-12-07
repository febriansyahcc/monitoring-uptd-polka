<?php

namespace App\Exports\Support;

use Carbon\CarbonImmutable;

/**
 * Periode data yang diunduh (inklusif di kedua ujung), per hari atau per bulan.
 */
final class ExportPeriod
{
    public const DAY = 'day';
    public const MONTH = 'month';

    private function __construct(
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly string $granularity,
    ) {}

    public static function days(CarbonImmutable $start, CarbonImmutable $end): self
    {
        return new self($start->startOfDay(), $end->endOfDay(), self::DAY);
    }

    public static function months(CarbonImmutable $start, CarbonImmutable $end): self
    {
        return new self($start->startOfMonth(), $end->endOfMonth(), self::MONTH);
    }

    public function isSingle(): bool
    {
        return $this->granularity === self::DAY
            ? $this->start->isSameDay($this->end)
            : $this->start->isSameMonth($this->end);
    }

    /** Untuk nama file, mis. "2026-11" atau "2026-11-01_2026-11-15". */
    public function slug(): string
    {
        $format = $this->granularity === self::DAY ? 'Y-m-d' : 'Y-m';

        return $this->isSingle()
            ? $this->start->format($format)
            : $this->start->format($format).'_'.$this->end->format($format);
    }

    /** Untuk judul file, mis. "November 2026" atau "1 November 2026 – 15 November 2026". */
    public function label(): string
    {
        $format = $this->granularity === self::DAY ? 'j F Y' : 'F Y';
        $start = $this->start->locale('id')->translatedFormat($format);

        return $this->isSingle()
            ? $start
            : $start.' – '.$this->end->locale('id')->translatedFormat($format);
    }
}
