<?php

namespace App\Exports\Contracts;

use App\Exports\Support\ExportPeriod;
use App\Exports\Support\ExportSheet;

/**
 * Satu modul yang datanya bisa diunduh (.xlsx / .csv) lewat ExportWriter.
 *
 * Kelas turunan cukup mendeskripsikan data; urusan format file, judul,
 * gaya sel dan streaming ke browser ditangani ExportWriter.
 */
interface Exportable
{
    /** Nama modul untuk judul file, mis. "Monitoring BBM". */
    public function title(): string;

    /** Awalan nama file tanpa periode & ekstensi, mis. "monitoring-bbm". */
    public function filenamePrefix(): string;

    public function period(): ExportPeriod;

    /**
     * Sheet-sheet berisi data. Untuk CSV hanya satu sheet yang ditulis
     * (dipilih lewat key, default sheet pertama).
     *
     * @return list<ExportSheet>
     */
    public function sheets(): array;
}
