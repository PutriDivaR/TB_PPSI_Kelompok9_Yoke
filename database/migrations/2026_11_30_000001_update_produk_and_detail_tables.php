<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('produk') && ! Schema::hasColumn('produk', 'gambar_produk')) {
            Schema::table('produk', function (Blueprint $table) {
                $table->string('gambar_produk', 255)->nullable()->after('kategori');
            });
        }

        if (Schema::hasTable('detail_forecast')) {
            if (Schema::hasColumn('detail_forecast', 'jumlah_kontainer') && ! Schema::hasColumn('detail_forecast', 'jumlah_karton')) {
                if (DB::getDriverName() === 'mysql') {
                    try {
                        DB::statement('ALTER TABLE detail_forecast DROP CHECK ck_detail_forecast_1');
                    } catch (Throwable $e) {
                    }
                }
                Schema::table('detail_forecast', function (Blueprint $table) {
                    $table->renameColumn('jumlah_kontainer', 'jumlah_karton');
                });
                if (DB::getDriverName() === 'mysql') {
                    try {
                        DB::statement('ALTER TABLE detail_forecast ADD CONSTRAINT ck_detail_forecast_1 CHECK (jumlah_karton > 0)');
                    } catch (Throwable $e) {
                    }
                }
            } elseif (! Schema::hasColumn('detail_forecast', 'jumlah_karton')) {
                Schema::table('detail_forecast', function (Blueprint $table) {
                    $table->integer('jumlah_karton')->default(1);
                });
            }
        }

        if (Schema::hasTable('detail_po')) {
            if (Schema::hasColumn('detail_po', 'jumlah_kontainer') && ! Schema::hasColumn('detail_po', 'jumlah_karton')) {
                if (DB::getDriverName() === 'mysql') {
                    try {
                        DB::statement('ALTER TABLE detail_po DROP CHECK ck_detail_po_1');
                    } catch (Throwable $e) {
                    }
                }
                Schema::table('detail_po', function (Blueprint $table) {
                    $table->renameColumn('jumlah_kontainer', 'jumlah_karton');
                });
                if (DB::getDriverName() === 'mysql') {
                    try {
                        DB::statement('ALTER TABLE detail_po ADD CONSTRAINT ck_detail_po_1 CHECK (jumlah_karton > 0)');
                    } catch (Throwable $e) {
                    }
                }
            } elseif (! Schema::hasColumn('detail_po', 'jumlah_karton')) {
                Schema::table('detail_po', function (Blueprint $table) {
                    $table->integer('jumlah_karton')->default(1);
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('produk') && Schema::hasColumn('produk', 'gambar_produk')) {
            Schema::table('produk', function (Blueprint $table) {
                $table->dropColumn('gambar_produk');
            });
        }

        if (Schema::hasTable('detail_forecast') && Schema::hasColumn('detail_forecast', 'jumlah_karton')) {
            if (DB::getDriverName() === 'mysql') {
                try {
                    DB::statement('ALTER TABLE detail_forecast DROP CHECK ck_detail_forecast_1');
                } catch (Throwable $e) {
                }
            }
            Schema::table('detail_forecast', function (Blueprint $table) {
                $table->renameColumn('jumlah_karton', 'jumlah_kontainer');
            });
            if (DB::getDriverName() === 'mysql') {
                try {
                    DB::statement('ALTER TABLE detail_forecast ADD CONSTRAINT ck_detail_forecast_1 CHECK (jumlah_kontainer > 0)');
                } catch (Throwable $e) {
                }
            }
        }

        if (Schema::hasTable('detail_po') && Schema::hasColumn('detail_po', 'jumlah_karton')) {
            if (DB::getDriverName() === 'mysql') {
                try {
                    DB::statement('ALTER TABLE detail_po DROP CHECK ck_detail_po_1');
                } catch (Throwable $e) {
                }
            }
            Schema::table('detail_po', function (Blueprint $table) {
                $table->renameColumn('jumlah_karton', 'jumlah_kontainer');
            });
            if (DB::getDriverName() === 'mysql') {
                try {
                    DB::statement('ALTER TABLE detail_po ADD CONSTRAINT ck_detail_po_1 CHECK (jumlah_kontainer > 0)');
                } catch (Throwable $e) {
                }
            }
        }
    }
};
