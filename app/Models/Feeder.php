<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Feeder extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'is_active',
        'sort_order',
    ];

    /** Penyulang aktif urut tampilan — kolom tabel Monitoring Arus (halaman & unduhan). */
    public static function activeOrdered(): Collection
    {
        return static::where('is_active', true)->orderBy('sort_order', 'asc')->get(['id', 'name', 'code']);
    }

    public function currentLogs(): HasMany
    {
        return $this->hasMany(CurrentLogRecord::class);
    }
}
