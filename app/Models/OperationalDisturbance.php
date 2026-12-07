<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class OperationalDisturbance extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_date',
        'event_time',
        'disturbance_type',
        'status',
        'description',
        'operator_name',
        'last_modified_time',
        'last_modified_date',
    ];

    /**
     * Kejadian dalam periode (inklusif). Halaman: terbaru dulu ('desc');
     * unduhan: kronologis ('asc').
     */
    public function scopeInPeriod(Builder $query, CarbonInterface $start, CarbonInterface $end, string $direction = 'desc'): Builder
    {
        return $query
            ->whereBetween('event_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('event_date', $direction)
            ->orderBy('event_time', $direction)
            ->orderBy('id', $direction);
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
