<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * PS Total harian (satu catatan per tanggal). Semua nilai diisi manual oleh operator;
 * PS Total tidak dihitung dari kWh PS + kWh Digital.
 */
class KwhPsLog extends Model
{
    public const VALUE_FIELDS = ['kwh_ps', 'kwh_digital', 'ps_total'];

    protected $fillable = [
        'recorded_date',
        'kwh_ps',
        'kwh_digital',
        'ps_total',
        'operator_name',
        'last_modified_time',
        'last_modified_date',
    ];

    public function scopeInPeriod(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query
            ->whereBetween('recorded_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('recorded_date');
    }

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($model) {
            $now = Carbon::now();
            $model->last_modified_time = $now->format('H:i:s');
            $model->last_modified_date = $now->format('Y-m-d');
        });
    }
}
