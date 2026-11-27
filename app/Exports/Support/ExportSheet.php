<?php

namespace App\Exports\Support;

use InvalidArgumentException;

/**
 * Satu sheet: kolom + baris data. Baris boleh berupa generator (lazy),
 * sehingga data rentang panjang tidak perlu dimuat sekaligus ke memori.
 */
final class ExportSheet
{
    /**
     * @param  string  $key  slug unik dalam satu export, dipakai memilih bagian untuk CSV
     * @param  string  $name  nama sheet di Excel (maks. 31 karakter)
     * @param  list<ExportColumn>  $columns
     * @param  iterable<array<int, mixed>>  $rows  tiap baris: nilai berurutan sesuai $columns
     */
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly array $columns,
        public readonly iterable $rows,
    ) {
        if ($columns === []) {
            throw new InvalidArgumentException("Sheet [{$key}] harus punya minimal satu kolom.");
        }

        if (mb_strlen($name) > 31) {
            throw new InvalidArgumentException("Nama sheet [{$name}] melebihi 31 karakter (batas Excel).");
        }
    }
}
