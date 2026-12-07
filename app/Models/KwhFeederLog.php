<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class KwhFeederLog extends Model
{
    use HasFactory;

    public const FEEDERS = [
        'GALALA_1' => 'Galala 1 (MVTIC #2)',
        'GALALA_2' => 'Galala 2 (MVTIC #1)',
        'WAIHERU_1' => 'Waiheru 1',
        'WAIHERU_3' => 'Waiheru 3',
        'WAYAME_1' => 'Wayame 1',
        'WAYAME_2' => 'Wayame 2',
        'HITU' => 'Hitu',
    ];

    // Pilihan stand akhir kWh produksi: meter + arah (export/import)
    public const STAND_CHOICES = [
        'pm800_ex' => 'PM 800 - EX',
        'pm800_im' => 'PM 800 - IM',
        'edmi_mk10_ex' => 'EDMI MK10 - EX',
        'edmi_mk10_im' => 'EDMI MK10 - IM',
    ];

    protected $fillable = [
        'recorded_date',
        'feeder',
        'pm800_ex',
        'pm800_im',
        'edmi_mk10_ex',
        'edmi_mk10_im',
        'operator_name',
        'last_modified_time',
        'last_modified_date',
    ];

    public const STAND_FIELDS = ['pm800_ex', 'pm800_im', 'edmi_mk10_ex', 'edmi_mk10_im'];

    /**
     * Baris dalam periode (inklusif), urut tanggal lalu penyulang. Dipakai halaman & unduhan.
     */
    public function scopeInPeriod(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query
            ->whereBetween('recorded_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('recorded_date')
            ->orderBy('feeder');
    }

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($model) {
            // Auto Audit Trail
            $now = Carbon::now();
            $model->last_modified_time = $now->format('H:i:s');
            $model->last_modified_date = $now->format('Y-m-d');
        });
    }
}
