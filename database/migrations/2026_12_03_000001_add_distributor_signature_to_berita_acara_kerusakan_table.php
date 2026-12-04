<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Padanan database/schema/patch_2026_12_klaim.sql: Stock Take Form ditandatangani SAM dan perwakilan distributor.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('berita_acara_kerusakan')) {
            return;
        }

        Schema::table('berita_acara_kerusakan', function (Blueprint $table) {
            if (! Schema::hasColumn('berita_acara_kerusakan', 'nama_penandatangan_distributor')) {
                $table->string('nama_penandatangan_distributor', 150)->nullable()->after('status');
            }
            if (! Schema::hasColumn('berita_acara_kerusakan', 'tanda_tangan_distributor')) {
                $table->string('tanda_tangan_distributor', 255)->nullable()->after('nama_penandatangan_distributor');
            }
        });

        DB::table('berita_acara_kerusakan')
            ->where('nomor_bak', 'like', 'BAK-%')
            ->update(['nomor_bak' => DB::raw("CONCAT('STF-', SUBSTRING(nomor_bak, 5))")]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('berita_acara_kerusakan')) {
            return;
        }

        Schema::table('berita_acara_kerusakan', function (Blueprint $table) {
            if (Schema::hasColumn('berita_acara_kerusakan', 'tanda_tangan_distributor')) {
                $table->dropColumn('tanda_tangan_distributor');
            }
            if (Schema::hasColumn('berita_acara_kerusakan', 'nama_penandatangan_distributor')) {
                $table->dropColumn('nama_penandatangan_distributor');
            }
        });
    }
};
