<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * REVISI 2: PS Total tidak lagi per penyulang dan tidak dihitung otomatis.
     * Satu catatan per tanggal di tabel baru kwh_ps_logs (kWh PS, kWh Digital, PS Total diisi manual).
     * Data lama per penyulang dijumlahkan per tanggal, lalu kolom PS di kwh_feeder_logs dihapus
     * sehingga tabel itu murni berisi stand akhir penyulang.
     */
    public function up(): void
    {
        Schema::create('kwh_ps_logs', function (Blueprint $table) {
            $table->id();
            $table->date('recorded_date')->unique();
            $table->decimal('kwh_ps', 15, 2)->nullable();
            $table->decimal('kwh_digital', 15, 2)->nullable();
            $table->decimal('ps_total', 15, 2)->nullable();
            $table->string('operator_name')->nullable();
            $table->string('last_modified_time', 10)->nullable();
            $table->date('last_modified_date')->nullable();
            $table->timestamps();
        });

        $rows = DB::table('kwh_feeder_logs')->whereNotNull('ps_total')->orderBy('recorded_date')->orderBy('updated_at')->get();

        foreach ($rows->groupBy('recorded_date') as $date => $group) {
            $latest = $group->sortBy('updated_at')->last();
            DB::table('kwh_ps_logs')->insert([
                'recorded_date' => $date,
                'kwh_ps' => $group->sum(fn ($row) => (float) $row->kwh_ps),
                'kwh_digital' => $group->sum(fn ($row) => (float) $row->kwh_digital),
                'ps_total' => $group->sum(fn ($row) => (float) $row->ps_total),
                'operator_name' => $latest->operator_name,
                'last_modified_time' => $latest->last_modified_time,
                'last_modified_date' => $latest->last_modified_date,
                'created_at' => $latest->created_at,
                'updated_at' => $latest->updated_at,
            ]);
        }

        // Baris yang hanya berisi PS (tanpa stand akhir) kini kosong
        DB::table('kwh_feeder_logs')
            ->whereNull('pm800_ex')->whereNull('pm800_im')->whereNull('edmi_mk10_ex')->whereNull('edmi_mk10_im')
            ->delete();

        Schema::table('kwh_feeder_logs', function (Blueprint $table) {
            $table->dropColumn(['kwh_ps', 'kwh_digital', 'ps_total']);
        });
    }

    /**
     * Struktur dikembalikan, tetapi PS per tanggal tidak bisa dibagi kembali ke penyulang:
     * data PS Total yang tercatat setelah migrasi ini hilang saat rollback.
     */
    public function down(): void
    {
        Schema::table('kwh_feeder_logs', function (Blueprint $table) {
            $table->decimal('kwh_ps', 15, 2)->nullable();
            $table->decimal('kwh_digital', 15, 2)->nullable();
            $table->decimal('ps_total', 15, 2)->nullable();
        });

        Schema::dropIfExists('kwh_ps_logs');
    }
};
