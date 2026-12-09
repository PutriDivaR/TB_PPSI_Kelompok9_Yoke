<?php

// tests/Pengujian/seed_uji.php - menyiapkan data uji D-01..D-06 (HANYA untuk database uji). Jalankan: php tests/Pengujian/seed_uji.php
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

if (DB::connection()->getDatabaseName() !== 'yoke_ppsi_uji') {
    throw new RuntimeException('Seed dibatalkan: database aktif harus yoke_ppsi_uji.');
}
DB::statement('SET FOREIGN_KEY_CHECKS=0');
try {
    foreach (['detail_penerimaan', 'penerimaan_barang', 'detail_pengiriman', 'milestone_pengiriman', 'pengiriman', 'detail_po', 'purchase_order', 'detail_forecast', 'forecast', 'sell_out', 'stok_gudang', 'pengguna', 'distributor', 'wilayah', 'produk', 'tahun_fiskal'] as $t) {
        DB::table($t)->truncate();
    }
} finally {
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
}
$w1 = DB::table('wilayah')->insertGetId(['nama_wilayah' => 'Sumatera Barat']);
$w2 = DB::table('wilayah')->insertGetId(['nama_wilayah' => 'Riau']);
$d1 = DB::table('distributor')->insertGetId(['nama' => 'CV Budiono Sejahtera', 'id_wilayah' => $w1, 'kontak' => '0812-0000-0001', 'alamat_gudang' => 'Padang', 'nomor_mou' => 'MoU/YFI/2026/001', 'status_aktif' => 1]);
$d2 = DB::table('distributor')->insertGetId(['nama' => 'PT Riau Makmur', 'id_wilayah' => $w2, 'kontak' => '0812-0000-0002', 'alamat_gudang' => 'Pekanbaru', 'nomor_mou' => 'MoU/YFI/2026/002', 'status_aktif' => 1]);
$u = fn ($n, $e, $p, $r, $d = null) => DB::table('pengguna')->insertGetId(['nama' => $n, 'email' => $e, 'kata_sandi' => Hash::make($p), 'id_peran' => $r, 'status_aktif' => 1, 'id_distributor' => $d]);
$u('Budiono', 'budiono@gmail.com', 'Budiono123_', 2, $d1);
$u('Logistik Pusat', 'logistik@gmail.com', 'Logistik123', 3);
$u('Admin Uji', 'admin@yoke.test', 'Admin12345', 1);
$u('SAM Uji', 'sam@yoke.test', 'Sam123456', 4);
$u('Distributor Dua', 'dist2@yoke.test', 'Dist2123456', 2, $d2);
foreach ([['SKU-A', 'Yoke Jus Jeruk 250ml', 85000], ['SKU-B', 'Yoke Teh Lemon 250ml', 90000], ['SKU-C', 'Yoke Air Mineral 600ml', 60000]] as [$k,$n,$h]) {
    DB::table('produk')->insert(['kode_sku' => $k, 'nama_produk' => $n, 'harga' => $h, 'karton_per_kontainer' => 2000, 'kategori' => 'Beverage']);
}
foreach ([['2023-10-01', '2024-09-30', 'Selesai'], ['2024-10-01', '2025-09-30', 'Selesai'], ['2025-10-01', '2026-09-30', 'Selesai'], ['2026-10-01', '2027-09-30', 'Aktif']] as [$a,$b,$s]) {
    DB::table('tahun_fiskal')->insert(['tanggal_mulai' => $a, 'tanggal_selesai' => $b, 'status' => $s]);
}
$sku = DB::table('produk')->where('kode_sku', 'SKU-A')->value('id_produk');
foreach ([['2026-02-15', 1200], ['2025-02-15', 200], ['2024-02-15', 400]] as [$t,$j]) {
    DB::table('sell_out')->insert(['id_distributor' => $d1, 'id_produk' => $sku, 'kanal' => 'General Trade', 'jumlah' => $j, 'tanggal' => $t]);
}
echo "seed ok d1=$d1 d2=$d2 skuA=$sku\n";
