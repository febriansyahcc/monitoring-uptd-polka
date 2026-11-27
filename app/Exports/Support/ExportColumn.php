<?php

namespace App\Exports\Support;

/**
 * Definisi satu kolom: label header + tipe data (menentukan format sel).
 */
final class ExportColumn
{
    public const TEXT = 'text';
    public const INTEGER = 'integer';
    public const DECIMAL = 'decimal';
    public const DATE = 'date';
    public const TIME = 'time';

    private function __construct(
        public readonly string $label,
        public readonly string $type,
        public readonly ?float $width = null,
        public readonly int $decimals = 2,
    ) {}

    public static function text(string $label, ?float $width = null): self
    {
        return new self($label, self::TEXT, $width);
    }

    public static function integer(string $label, ?float $width = null): self
    {
        return new self($label, self::INTEGER, $width);
    }

    public static function decimal(string $label, int $decimals = 2, ?float $width = null): self
    {
        return new self($label, self::DECIMAL, $width, $decimals);
    }

    /** Nilai: string Y-m-d atau DateTimeInterface. */
    public static function date(string $label, ?float $width = null): self
    {
        return new self($label, self::DATE, $width);
    }

    /** Nilai: string "HH:MM" / "HH:MM:SS"; ditulis sebagai teks "HH:MM". */
    public static function time(string $label, ?float $width = null): self
    {
        return new self($label, self::TIME, $width);
    }
}
