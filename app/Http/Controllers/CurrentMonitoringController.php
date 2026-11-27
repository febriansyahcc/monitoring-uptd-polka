<?php

namespace App\Http\Controllers;

use App\Exports\CurrentMonitoringExport;
use App\Exports\ExportWriter;
use App\Http\Requests\ExportRequest;
use App\Support\PhaseCurrent;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use App\Models\Feeder;
use App\Models\CurrentLogRecord;
use Inertia\Inertia;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CurrentMonitoringController extends Controller
{
    public const SHIFT_INTERVALS = [
        'pagi' => [
            '08.30', '09.00', '09.30', '10.00', '10.30', '11.00', '11.30', '12.00',
            '12.30', '13.00', '13.30', '14.00', '14.30', '15.00', '15.30', '16.00'
        ],
        'sore' => [
            '16.30', '17.00', '17.30', '18.00', '18.30', '19.00', '19.30', '20.00',
            '20.30', '21.00', '21.30', '22.00', '22.30', '23.00', '23.30', '24.00'
        ],
        'malam' => [
            '00.30', '01.00', '01.30', '02.00', '02.30', '03.00', '03.30', '04.00',
            '04.30', '05.00', '05.30', '06.00', '06.30', '07.00', '07.30', '08.00'
        ]
    ];

    /**
     * Arus tiap fasa: nilai arus penyulang dikurangi angka berikut per fasa
     * (0 = sama dengan data beban dan arus penyulang). Key = kode feeder.
     */
    public const PHASE_REDUCTIONS = [
        'WYM-02' => ['label' => 'Wayame 2', 'R' => 2, 'S' => 0, 'T' => 0],
        'WHR-01' => ['label' => 'Waiheru 1', 'R' => 2, 'S' => 5, 'T' => 0],
        'HTU-01' => ['label' => 'Hitu', 'R' => 4, 'S' => 4, 'T' => 0],
        'MVT-02' => ['label' => 'Galala 1 (MVTIC 2)', 'R' => 2, 'S' => 0, 'T' => 0],
        'MVT-01' => ['label' => 'Galala 2 (MVTIC 1)', 'R' => 2, 'S' => 3, 'T' => 0],
    ];

    public function index(Request $request)
    {
        $date = $request->input('date', Carbon::today()->format('Y-m-d'));
        $shift = strtolower($request->input('shift', 'pagi'));

        if (!array_key_exists($shift, self::SHIFT_INTERVALS)) {
            $shift = 'pagi';
        }

        $feeders = Feeder::activeOrdered();

        $intervals = self::SHIFT_INTERVALS[$shift];

        // Fetch logs for date and shift
        $logs = CurrentLogRecord::forDate($date, $shift)->get();

        // Key logs by interval and feeder_id
        $logsByKey = [];
        foreach ($logs as $log) {
            $logsByKey[$log->time_interval][$log->feeder_id] = $log;
        }

        // Construct matrix
        $matrix = [];
        foreach ($intervals as $interval) {
            $feederValues = [];
            $lastModifiedFormatted = null;
            $operatorName = null;

            foreach ($feeders as $feeder) {
                $record = $logsByKey[$interval][$feeder->id] ?? null;
                $feederValues[$feeder->id] = $record ? $record->current_value : null;

                if ($record && $record->operator_name && !$operatorName) {
                    $operatorName = $record->operator_name;
                }

                if ($record && $record->last_modified_time && !$lastModifiedFormatted) {
                    $time = $record->last_modified_time;
                    $logDate = $record->last_modified_date ? Carbon::parse($record->last_modified_date)->format('d/m/Y') : Carbon::parse($date)->format('d/m/Y');
                    $operator = $record->operator_name ?: 'Operator';
                    $lastModifiedFormatted = "{$time}, {$logDate}, {$operator}";
                }
            }

            $matrix[] = [
                'interval' => $interval,
                'values' => $feederValues,
                'operator_name' => $operatorName ?: '',
                'last_modified' => $lastModifiedFormatted ?: '-',
            ];
        }

        // Arus tiap fasa (R/S/T) dihitung dari matriks arus penyulang
        $phaseFeeders = PhaseCurrent::feeders($feeders);

        $phaseMatrix = collect($matrix)->map(function ($row) use ($phaseFeeders) {
            $values = [];
            foreach ($phaseFeeders as $feeder) {
                $values[$feeder['id']] = PhaseCurrent::values($row['values'][$feeder['id']] ?? null, $feeder['reductions']);
            }

            return [
                'interval' => $row['interval'],
                'values' => $values,
                'last_modified' => $row['last_modified'],
            ];
        });

        return Inertia::render('CurrentMonitoring/Index', [
            'feeders' => $feeders,
            'matrix' => $matrix,
            'phaseFeeders' => $phaseFeeders,
            'phaseMatrix' => $phaseMatrix,
            'selectedDate' => $date,
            'selectedShift' => $shift,
            'intervals' => $intervals,
            'shifts' => [
                ['key' => 'pagi', 'label' => 'Shift Pagi (08:00 - 16:00)'],
                ['key' => 'sore', 'label' => 'Shift Sore (16:00 - 00:00)'],
                ['key' => 'malam', 'label' => 'Shift Malam (00:00 - 08:00)'],
            ]
        ]);
    }

    /**
     * Unduh data: mengikuti filter tanggal + shift halaman, atau rentang maks. 31 hari
     * (semua shift). XLSX = Beban penyulang + Arus per fasa; CSV = satu bagian (`section`).
     */
    public function export(ExportRequest $request, ExportWriter $writer)
    {
        $section = $request->section();
        if ($section !== null && ! in_array($section, CurrentMonitoringExport::SECTIONS, true)) {
            throw ValidationException::withMessages(['section' => 'Bagian data tidak dikenal.']);
        }

        $period = $request->dailyPeriod(31);
        $shift = $request->isRange() ? null : ($request->validated('shift') ?? 'pagi');

        return $writer->download(
            new CurrentMonitoringExport($period, $shift),
            $request->fileFormat(),
            $section,
            $request->user()?->name,
        );
    }

    public function storeOrUpdate(Request $request)
    {
        $shift = $request->input('shift');

        $validated = $request->validate([
            'date' => 'required|date',
            'shift' => 'required|in:pagi,sore,malam',
            'time_interval' => ['required', 'string', Rule::in($this->intervalsFor($shift))],
            'operator_name' => 'nullable|string|max:100',
            'values' => 'required|array',
            'values.*' => 'nullable|numeric|min:0|max:99999.99',
        ]);

        $this->saveInterval(
            $validated['date'],
            $validated['shift'],
            $validated['time_interval'],
            $this->operatorName($request, $validated['operator_name'] ?? null),
            $validated['values'],
            Carbon::now()
        );

        return redirect()->back()->with('success', "Data interval {$validated['time_interval']} berhasil disimpan.");
    }

    /**
     * Simpan beberapa baris interval sekaligus (tombol "Simpan Semua").
     */
    public function storeBatch(Request $request)
    {
        $shift = $request->input('shift');

        $validated = $request->validate([
            'date' => 'required|date',
            'shift' => 'required|in:pagi,sore,malam',
            'rows' => 'required|array|min:1',
            'rows.*.time_interval' => ['required', 'string', 'distinct', Rule::in($this->intervalsFor($shift))],
            'rows.*.operator_name' => 'nullable|string|max:100',
            'rows.*.values' => 'required|array',
            'rows.*.values.*' => 'nullable|numeric|min:0|max:99999.99',
        ]);

        $now = Carbon::now();

        DB::transaction(function () use ($validated, $request, $now) {
            foreach ($validated['rows'] as $row) {
                $this->saveInterval(
                    $validated['date'],
                    $validated['shift'],
                    $row['time_interval'],
                    $this->operatorName($request, $row['operator_name'] ?? null),
                    $row['values'],
                    $now
                );
            }
        });

        $count = count($validated['rows']);

        return redirect()->back()->with('success', "{$count} baris interval berhasil disimpan.");
    }

    /**
     * Daftar interval sah untuk shift (kosong bila shift tidak valid; validasi `shift` yang melaporkan errornya).
     */
    private function intervalsFor(mixed $shift): array
    {
        return is_string($shift) ? (self::SHIFT_INTERVALS[$shift] ?? []) : [];
    }

    /**
     * Operator kosong -> nama akun yang login (BUG-14), bukan teks "Operator".
     */
    private function operatorName(Request $request, ?string $input): string
    {
        return trim((string) $input) !== '' ? trim($input) : ($request->user()?->name ?? 'Operator');
    }

    /**
     * Simpan satu baris interval. Nilai yang dikosongkan menghapus catatan feeder tersebut,
     * sehingga salah input bisa dikoreksi dan baris tidak tertahan sebagai "belum disimpan".
     */
    private function saveInterval(string $date, string $shift, string $interval, string $operator, array $values, Carbon $now): void
    {
        $validFeederIds = Feeder::where('is_active', true)->pluck('id')->all();

        foreach ($values as $feederId => $val) {
            if (!in_array((int) $feederId, $validFeederIds, true)) {
                continue;
            }

            $key = [
                'recorded_date' => $date,
                'shift' => $shift,
                'time_interval' => $interval,
                'feeder_id' => $feederId,
            ];

            if ($val === null || $val === '') {
                CurrentLogRecord::where($key)->delete();
                continue;
            }

            CurrentLogRecord::updateOrCreate($key, [
                'current_value' => $val,
                'operator_name' => $operator,
                'last_modified_time' => $now->format('H:i:s'),
                'last_modified_date' => $now->format('Y-m-d'),
            ]);
        }
    }
}
