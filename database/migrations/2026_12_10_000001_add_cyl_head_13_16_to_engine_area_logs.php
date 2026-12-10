<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * REVISI 3 Engine Area (CAT): Cylinder Head Temp. jadi No 1 - 16.
     * Pilihan Pressure "Air Inlet Restriction" dihapus hanya di model; kolom
     * press_air_inlet_restriction dibiarkan agar data lama tetap aman.
     */
    public function up(): void
    {
        Schema::table('engine_area_logs', function (Blueprint $table) {
            $after = 'cyl_head_no12';
            foreach (range(13, 16) as $i) {
                $table->decimal("cyl_head_no{$i}", 8, 2)->nullable()->after($after);
                $after = "cyl_head_no{$i}";
            }
        });
    }

    public function down(): void
    {
        Schema::table('engine_area_logs', function (Blueprint $table) {
            $table->dropColumn(['cyl_head_no13', 'cyl_head_no14', 'cyl_head_no15', 'cyl_head_no16']);
        });
    }
};
