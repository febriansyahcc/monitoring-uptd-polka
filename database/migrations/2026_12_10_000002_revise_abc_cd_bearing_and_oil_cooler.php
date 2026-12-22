<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * REVISI 3 ABC #6:
     * - Control Panel: CD Bearing jadi dua (1 dan 2). Kolom lama cd_bearing diganti nama
     *   jadi cd_bearing_1 sehingga data lama ikut pindah.
     * - Engine Area: Oil Cooler Oil & Water masing-masing punya Temp IN/OUT dan Tekanan IN/OUT.
     */
    public function up(): void
    {
        Schema::table('abc_control_panel_logs', function (Blueprint $table) {
            $table->renameColumn('cd_bearing', 'cd_bearing_1');
        });

        Schema::table('abc_control_panel_logs', function (Blueprint $table) {
            $table->decimal('cd_bearing_2', 12, 2)->nullable()->after('cd_bearing_1');
        });

        Schema::table('abc_engine_area_logs', function (Blueprint $table) {
            $table->decimal('oil_cooler_oil_temp_out', 12, 2)->nullable()->after('oil_cooler_oil_temp_in');
            $table->decimal('oil_cooler_oil_tekanan_in', 12, 2)->nullable()->after('oil_cooler_oil_temp_out');
            $table->decimal('oil_cooler_water_temp_out', 12, 2)->nullable()->after('oil_cooler_water_temp_in');
            $table->decimal('oil_cooler_water_tekanan_in', 12, 2)->nullable()->after('oil_cooler_water_temp_out');
        });
    }

    public function down(): void
    {
        Schema::table('abc_engine_area_logs', function (Blueprint $table) {
            $table->dropColumn([
                'oil_cooler_oil_temp_out', 'oil_cooler_oil_tekanan_in',
                'oil_cooler_water_temp_out', 'oil_cooler_water_tekanan_in',
            ]);
        });

        Schema::table('abc_control_panel_logs', function (Blueprint $table) {
            $table->dropColumn('cd_bearing_2');
        });

        Schema::table('abc_control_panel_logs', function (Blueprint $table) {
            $table->renameColumn('cd_bearing_1', 'cd_bearing');
        });
    }
};
