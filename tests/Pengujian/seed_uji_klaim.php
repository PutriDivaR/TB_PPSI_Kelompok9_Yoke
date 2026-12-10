<?php

// tests/Pengujian/seed_uji_klaim.php - data uji Modul Klaim Retur (D-K01..D-K05), HANYA untuk database uji.
// Menjalankan seed_uji.php (akun & master D-01..D-06) lalu menambah kedatangan kontainer untuk klaim.
// Jalankan dari root proyek: php tests/Pengujian/seed_uji_klaim.php
use Illuminate\Support\Facades\DB;

require __DIR__.'/seed_uji.php';

DB::statement('SET FOREIGN_KEY_CHECKS=0');
try {
    foreach (['foto_bukti', 'berita_acara_kerusakan', 'detail_klaim', 'klaim', 'log_aktivitas'] as $t) {
        DB::table($t)->truncate();
    }
} finally {
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
}

$sku = DB::table('produk')->pluck('id_produk', 'kode_sku');
$d1 = DB::table('distributor')->where('nama', 'CV Budiono Sejahtera')->value('id_distributor');
$tf = DB::table('tahun_fiskal')->where('status', 'Aktif')->value('id_tahun_fiskal');
$fc = DB::table('forecast')->insertGetId(['id_distributor' => $d1, 'id_tahun_fiskal' => $tf, 'periode' => now()->startOfMonth()->toDateString(), 'tanggal_pengajuan' => now()->subMonths(2), 'status' => 'Disetujui']);
$dpo = [];
foreach ($sku as $kodeSku => $idProduk) {
    DB::table('detail_forecast')->insert(['id_forecast' => $fc, 'id_produk' => $idProduk, 'jumlah_karton' => 2000, 'jumlah_disetujui' => 2000]);
}
$po = DB::table('purchase_order')->insertGetId(['nomor_po' => 'PO-UJI-KLM-001', 'id_forecast' => $fc, 'tanggal_pengajuan' => now()->subMonths(2), 'status' => 'Disetujui']);

// [kontainer, tanggal terima, [[sku, dikirim, diterima, baik]]]; batas klaim = 7 hari kerja sejak diterima.
$kedatangan = [
    'D-K01' => ['UJIK 0000001', now()->subWeekday()->setTime(9, 0), [['SKU-A', 500, 500, 460], ['SKU-B', 500, 480, 480]]],
    'D-K02' => ['UJIK 0000002', now()->subWeekday()->setTime(10, 0), [['SKU-A', 500, 500, 470]]],
    'D-K03' => ['UJIK 0000003', now()->subWeekdays(12)->setTime(9, 0), [['SKU-C', 500, 500, 490]]],
];
foreach ($kedatangan as $kode => [$kontainer, $tiba, $baris]) {
    $kirim = DB::table('pengiriman')->insertGetId(['id_po' => $po, 'nomor_kontainer' => $kontainer, 'nama_vessel' => 'KM Uji Klaim', 'eta_awal' => $tiba->toDateString(), 'eta_terkini' => $tiba->toDateString(), 'status' => 'Diterima']);
    $terima = DB::table('penerimaan_barang')->insertGetId(['id_pengiriman' => $kirim, 'tanggal_terima' => $tiba]);
    foreach ($baris as [$kodeSku, $dikirim, $diterima, $baik]) {
        // Detail PO unik per PO dan produk; beberapa kontainer berbagi baris PO yang sama.
        $dpo[$kodeSku] ??= DB::table('detail_po')->insertGetId(['id_po' => $po, 'id_produk' => $sku[$kodeSku], 'jumlah_karton' => 2000]);
        $dkirim = DB::table('detail_pengiriman')->insertGetId(['id_pengiriman' => $kirim, 'id_detail_po' => $dpo[$kodeSku], 'jumlah_dikirim' => $dikirim]);
        DB::table('detail_penerimaan')->insert(['id_penerimaan' => $terima, 'id_detail_pengiriman' => $dkirim, 'jumlah_diterima' => $diterima, 'jumlah_baik' => $baik, 'kondisi' => $baik < $diterima ? 'Sebagian Rusak' : 'Baik']);
    }
    echo "$kode $kontainer id_penerimaan=$terima tiba=".$tiba->toDateString()."\n";
}
echo "seed klaim ok\n";
