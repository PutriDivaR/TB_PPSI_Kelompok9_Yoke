<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tahun_fiskal')) {
            Schema::table('tahun_fiskal', function (Blueprint $table) {
                if (! Schema::hasColumn('tahun_fiskal', 'target_tahunan')) {
                    $table->integer('target_tahunan')->nullable()->after('status');
                }
                if (! Schema::hasColumn('tahun_fiskal', 'persen_seasonal')) {
                    $table->integer('persen_seasonal')->nullable()->after('target_tahunan');
                }
            });

            if (DB::getDriverName() === 'mysql') {
                try {
                    DB::statement('ALTER TABLE tahun_fiskal ADD CONSTRAINT ck_tahun_fiskal_2 CHECK (target_tahunan IS NULL OR target_tahunan > 0)');
                } catch (Throwable $e) {
                }
                try {
                    DB::statement('ALTER TABLE tahun_fiskal ADD CONSTRAINT ck_tahun_fiskal_3 CHECK (persen_seasonal IS NULL OR (persen_seasonal >= 1 AND persen_seasonal <= 99))');
                } catch (Throwable $e) {
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tahun_fiskal')) {
            if (DB::getDriverName() === 'mysql') {
                try {
                    DB::statement('ALTER TABLE tahun_fiskal DROP CHECK ck_tahun_fiskal_2');
                } catch (Throwable $e) {
                }
                try {
                    DB::statement('ALTER TABLE tahun_fiskal DROP CHECK ck_tahun_fiskal_3');
                } catch (Throwable $e) {
                }
            }

            Schema::table('tahun_fiskal', function (Blueprint $table) {
                if (Schema::hasColumn('tahun_fiskal', 'persen_seasonal')) {
                    $table->dropColumn('persen_seasonal');
                }
                if (Schema::hasColumn('tahun_fiskal', 'target_tahunan')) {
                    $table->dropColumn('target_tahunan');
                }
            });
        }
    }
};
