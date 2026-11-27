<?php

namespace App\Exports;

use App\Exports\Contracts\Exportable;
use App\Exports\Support\ExportColumn;
use App\Exports\Support\ExportSheet;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\CSV\Options as CsvOptions;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menulis sebuah Exportable ke .xlsx atau .csv dan men-stream-nya ke browser.
 *
 * - XLSX: baris judul (aplikasi, modul, periode, waktu unduh), header tebal
 *   yang dibekukan + filter, angka & tanggal sebagai nilai asli (bisa dijumlah).
 * - CSV : header + data saja, UTF-8 BOM, pemisah ";" dan desimal "," agar
 *   langsung terbaca rapi oleh Excel berlokal Indonesia.
 */
class ExportWriter
{
    public const XLSX = 'xlsx';
    public const CSV = 'csv';
    public const FORMATS = [self::XLSX, self::CSV];

    /** Baris judul di atas header pada XLSX (judul, periode, diunduh, kosong). */
    private const XLSX_TITLE_ROWS = 4;

    public function download(Exportable $export, string $format, ?string $sheetKey = null, ?string $generatedBy = null): StreamedResponse
    {
        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException("Format export [{$format}] tidak didukung.");
        }

        $sheets = $export->sheets();
        if ($format === self::CSV) {
            $sheets = [$this->pickSheet($sheets, $sheetKey)];
        }

        // CSV dari export multi-sheet: sertakan nama bagian di nama file.
        $filename = $this->filename($export, $format, $format === self::CSV && count($export->sheets()) > 1 ? $sheets[0]->key : null);

        $response = new StreamedResponse(function () use ($export, $format, $sheets, $generatedBy) {
            $format === self::XLSX
                ? $this->writeXlsx($export, $sheets, $generatedBy)
                : $this->writeCsv($sheets[0]);
        });

        $response->headers->set('Content-Type', $format === self::XLSX
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition('attachment', $filename));
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public function filename(Exportable $export, string $format, ?string $sheetKey = null): string
    {
        return implode('_', array_filter([
            $export->filenamePrefix(),
            $sheetKey,
            $export->period()->slug(),
        ])).'.'.$format;
    }

    /** @param  list<ExportSheet>  $sheets */
    private function pickSheet(array $sheets, ?string $key): ExportSheet
    {
        if ($key === null || $key === '') {
            return $sheets[0];
        }

        foreach ($sheets as $sheet) {
            if ($sheet->key === $key) {
                return $sheet;
            }
        }

        throw new InvalidArgumentException("Bagian export [{$key}] tidak dikenal.");
    }

    // ------------------------------------------------------------------ XLSX

    /** @param  list<ExportSheet>  $sheets */
    private function writeXlsx(Exportable $export, array $sheets, ?string $generatedBy): void
    {
        $options = new XlsxOptions;
        $options->setTempFolder($this->tempFolder());

        $writer = new XlsxWriter($options);
        $writer->openToFile('php://output');

        $titleStyle = (new Style)->setFontBold()->setFontSize(14);
        $metaStyle = (new Style)->setFontItalic()->setFontColor('595959');
        $headerStyle = (new Style)
            ->setFontBold()
            ->setFontColor('FFFFFF')
            ->setBackgroundColor('1F4E79')
            ->setShouldWrapText();

        $generatedAt = CarbonImmutable::now()->format('d/m/Y H:i');
        $meta = 'Diunduh: '.$generatedAt.($generatedBy ? ' oleh '.$generatedBy : '');

        foreach ($sheets as $index => $sheet) {
            $current = $index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $current->setName($sheet->name);

            $headerRow = self::XLSX_TITLE_ROWS + 1;
            $current->setSheetView((new SheetView)->setFreezeRow($headerRow + 1));
            $current->setAutoFilter(new AutoFilter(0, $headerRow, count($sheet->columns) - 1, $headerRow));

            foreach ($sheet->columns as $i => $column) {
                $current->setColumnWidth($column->width ?? $this->defaultWidth($column), $i + 1);
            }

            $writer->addRow(Row::fromValues([config('app.name').' — '.$export->title()], $titleStyle));
            $writer->addRow(Row::fromValues(['Periode: '.$export->period()->label()], $metaStyle));
            $writer->addRow(Row::fromValues([$meta], $metaStyle));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(array_map(fn (ExportColumn $c) => $c->label, $sheet->columns), $headerStyle));

            $styles = array_map(fn (ExportColumn $c) => $this->xlsxStyle($c), $sheet->columns);

            foreach ($sheet->rows as $values) {
                $cells = [];
                foreach ($sheet->columns as $i => $column) {
                    $cells[] = Cell::fromValue($this->xlsxValue($column, $values[$i] ?? null), $styles[$i]);
                }
                $writer->addRow(new Row($cells));
            }
        }

        $writer->close();
    }

    private function xlsxStyle(ExportColumn $column): ?Style
    {
        return match ($column->type) {
            ExportColumn::INTEGER => (new Style)->setFormat('#,##0'),
            ExportColumn::DECIMAL => (new Style)->setFormat($column->decimals > 0
                ? '#,##0.'.str_repeat('0', $column->decimals)
                : '#,##0'),
            ExportColumn::DATE => (new Style)->setFormat('dd/mm/yyyy'),
            default => null,
        };
    }

    private function xlsxValue(ExportColumn $column, mixed $value): null|DateTimeInterface|float|int|string
    {
        if ($value === null || $value === '') {
            return null; // sel kosong = "tidak ada data", bukan 0
        }

        return match ($column->type) {
            ExportColumn::INTEGER => (int) $value,
            ExportColumn::DECIMAL => (float) $value,
            ExportColumn::DATE => $this->toDate($value),
            ExportColumn::TIME => $this->toTime($value),
            // Sel string XLSX tidak pernah dievaluasi sebagai formula: tulis apa adanya.
            default => (string) $value,
        };
    }

    private function defaultWidth(ExportColumn $column): float
    {
        return match ($column->type) {
            ExportColumn::DATE => 12,
            ExportColumn::TIME => 8,
            ExportColumn::INTEGER, ExportColumn::DECIMAL => max(12, min(24, mb_strlen($column->label) + 2)),
            default => max(14, min(40, mb_strlen($column->label) + 4)),
        };
    }

    // ------------------------------------------------------------------- CSV

    private function writeCsv(ExportSheet $sheet): void
    {
        $options = new CsvOptions;
        $options->FIELD_DELIMITER = ';';
        $options->SHOULD_ADD_BOM = true;

        $writer = new CsvWriter($options);
        $writer->openToFile('php://output');

        $writer->addRow(Row::fromValues(array_map(fn (ExportColumn $c) => $c->label, $sheet->columns)));

        foreach ($sheet->rows as $values) {
            $row = [];
            foreach ($sheet->columns as $i => $column) {
                $row[] = $this->csvValue($column, $values[$i] ?? null);
            }
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();
    }

    private function csvValue(ExportColumn $column, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($column->type) {
            ExportColumn::INTEGER => (string) (int) $value,
            // Desimal pakai koma, tanpa pemisah ribuan: dibaca sebagai angka oleh Excel lokal ID.
            ExportColumn::DECIMAL => str_replace('.', ',', $this->trimDecimal((float) $value, $column->decimals)),
            ExportColumn::DATE => $this->toDate($value)->format('d/m/Y'),
            ExportColumn::TIME => $this->toTime($value),
            default => $this->safeText((string) $value),
        };
    }

    private function trimDecimal(float $value, int $decimals): string
    {
        $formatted = number_format($value, max($decimals, 0), '.', '');

        return str_contains($formatted, '.') ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    // ---------------------------------------------------------------- shared

    private function toDate(mixed $value): DateTimeInterface
    {
        return $value instanceof DateTimeInterface
            ? CarbonImmutable::instance($value)->startOfDay()
            : CarbonImmutable::parse((string) $value)->startOfDay();
    }

    private function toTime(mixed $value): string
    {
        return $value instanceof DateTimeInterface
            ? $value->format('H:i')
            : substr((string) $value, 0, 5);
    }

    /**
     * Cegah CSV/formula injection: teks yang diawali = + - @ tab atau CR
     * diberi apostrof agar tidak dieksekusi Excel. Penanda "-" (tanpa data)
     * dan angka negatif biasa dibiarkan.
     */
    private function safeText(string $value): string
    {
        if ($value === '' || $value === '-' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    private function tempFolder(): string
    {
        $path = storage_path('framework/cache/export');
        File::ensureDirectoryExists($path);

        return $path;
    }
}
