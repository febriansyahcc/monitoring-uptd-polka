<?php

namespace App\Http\Requests;

use App\Exports\ExportWriter;
use App\Exports\Support\ExportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Parameter unduh data, dipakai semua modul.
 *
 * mode=filter (default): periode = filter halaman saat ini
 *   (param `date` Y-m-d untuk modul harian, `month` Y-m untuk modul bulanan).
 * mode=range: periode = `start` s.d. `end` (inklusif), dibatasi per modul.
 *
 * Hak akses ditangani middleware permission:<modul>.view di route.
 */
class ExportRequest extends FormRequest
{
    public const MODE_FILTER = 'filter';
    public const MODE_RANGE = 'range';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'format' => ['required', Rule::in(ExportWriter::FORMATS)],
            'mode' => ['nullable', Rule::in([self::MODE_FILTER, self::MODE_RANGE])],
            'section' => ['nullable', 'string', 'max:50'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
            'shift' => ['nullable', Rule::in(['pagi', 'sore', 'malam'])],
            'start' => ['nullable', 'string', 'max:10'],
            'end' => ['nullable', 'string', 'max:10'],
        ];
    }

    public function messages(): array
    {
        return [
            'format.required' => 'Pilih format file (Excel atau CSV).',
            'format.in' => 'Format file harus Excel (.xlsx) atau CSV (.csv).',
            'mode.in' => 'Mode unduh tidak dikenal.',
            'date.date_format' => 'Format tanggal tidak valid.',
            'month.date_format' => 'Format bulan tidak valid.',
            'shift.in' => 'Shift harus pagi, sore, atau malam.',
        ];
    }

    public function fileFormat(): string
    {
        return $this->validated('format');
    }

    public function section(): ?string
    {
        return $this->validated('section');
    }

    public function isRange(): bool
    {
        return $this->validated('mode') === self::MODE_RANGE;
    }

    /**
     * Periode harian: filter `date` atau rentang maks. $maxDays hari.
     */
    public function dailyPeriod(int $maxDays = 31): ExportPeriod
    {
        if (! $this->isRange()) {
            $date = $this->validated('date')
                ? CarbonImmutable::createFromFormat('!Y-m-d', $this->validated('date'))
                : CarbonImmutable::today();

            return ExportPeriod::days($date, $date);
        }

        [$start, $end] = $this->rangeBounds('Y-m-d', 'tanggal');

        if ($end->greaterThan(CarbonImmutable::today())) {
            $this->fail('end', 'Tanggal akhir tidak boleh melewati hari ini.');
        }

        if ((int) $start->diffInDays($end) + 1 > $maxDays) {
            $this->fail('end', "Rentang maksimal {$maxDays} hari.");
        }

        return ExportPeriod::days($start, $end);
    }

    /**
     * Periode bulanan: filter `month` atau rentang maks. $maxMonths bulan.
     */
    public function monthlyPeriod(int $maxMonths = 12): ExportPeriod
    {
        if (! $this->isRange()) {
            $month = $this->validated('month')
                ? CarbonImmutable::createFromFormat('!Y-m', $this->validated('month'))
                : CarbonImmutable::today()->startOfMonth();

            return ExportPeriod::months($month, $month);
        }

        [$start, $end] = $this->rangeBounds('Y-m', 'bulan');

        if ($end->greaterThan(CarbonImmutable::today()->startOfMonth())) {
            $this->fail('end', 'Bulan akhir tidak boleh melewati bulan ini.');
        }

        $months = ($end->year - $start->year) * 12 + ($end->month - $start->month) + 1;
        if ($months > $maxMonths) {
            $this->fail('end', "Rentang maksimal {$maxMonths} bulan.");
        }

        return ExportPeriod::months($start, $end);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function rangeBounds(string $format, string $unit): array
    {
        $start = $this->parse('start', $format, "Tanggal mulai harus berupa {$unit} yang valid.", "Isi {$unit} mulai.");
        $end = $this->parse('end', $format, "Tanggal akhir harus berupa {$unit} yang valid.", "Isi {$unit} akhir.");

        if ($end->lessThan($start)) {
            $this->fail('end', ucfirst($unit).' akhir tidak boleh sebelum '.$unit.' mulai.');
        }

        return [$start, $end];
    }

    private function parse(string $field, string $format, string $invalid, string $required): CarbonImmutable
    {
        $value = $this->validated($field);

        if ($value === null || $value === '') {
            $this->fail($field, $required);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!'.$format, $value);
        } catch (Throwable) {
            $date = false;
        }

        // Tolak juga tanggal yang "meluap" (mis. 2026-02-30 → 2 Maret).
        if (! $date || $date->format($format) !== $value) {
            $this->fail($field, $invalid);
        }

        return $date;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
