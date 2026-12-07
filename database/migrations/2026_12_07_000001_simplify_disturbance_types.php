<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * REVISI 2: jenis gangguan diringkas menjadi Trip Penyulang, Trip Engine, Lain-lain.
     * "Trip Feeder" = Trip Penyulang. Jenis lama lainnya menjadi "Lain-lain" dan nama
     * jenis aslinya disimpan di depan keterangan supaya informasinya tidak hilang.
     */
    private const KEPT = ['Trip Penyulang', 'Trip Engine', 'Lain-lain'];

    public function up(): void
    {
        DB::table('operational_disturbances')
            ->where('disturbance_type', 'Trip Feeder')
            ->update(['disturbance_type' => 'Trip Penyulang']);

        DB::table('operational_disturbances')
            ->whereNotIn('disturbance_type', self::KEPT)
            ->orderBy('id')
            ->each(function ($row) {
                $description = trim((string) $row->description);
                DB::table('operational_disturbances')->where('id', $row->id)->update([
                    'disturbance_type' => 'Lain-lain',
                    'description' => $description === '' || $description === '-'
                        ? $row->disturbance_type
                        : "{$row->disturbance_type}: {$description}",
                ]);
            });
    }

    public function down(): void
    {
        // Pemetaan ke "Lain-lain" tidak bisa dibalik dengan pasti; hanya Trip Penyulang yang dikembalikan.
        DB::table('operational_disturbances')
            ->where('disturbance_type', 'Trip Penyulang')
            ->update(['disturbance_type' => 'Trip Feeder']);
    }
};
