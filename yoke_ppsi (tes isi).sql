-- --------------------------------------------------------
-- Host:                         127.0.0.1
-- Server version:               8.4.3 - MySQL Community Server - GPL
-- Server OS:                    Win64
-- HeidiSQL Version:             12.8.0.6908
-- --------------------------------------------------------

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

-- Dumping data for table yoke_ppsi.berita_acara_kerusakan: ~2 rows (approximately)
INSERT INTO `berita_acara_kerusakan` (`id_bak`, `id_klaim`, `nomor_bak`, `id_pengesah`, `tanggal_pengesahan`, `tanda_tangan_digital`, `status`) VALUES
	(1, 1, 'BAK-00001', 6, '2026-12-14 10:00:00', 'klaim/tanda-tangan/bak-00001.png', 'Disahkan');

-- Dumping data for table yoke_ppsi.cache: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.cache_locks: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.detail_forecast: ~27 rows (approximately)
INSERT INTO `detail_forecast` (`id_detail_forecast`, `id_forecast`, `id_produk`, `jumlah_karton`, `jumlah_disetujui`) VALUES
	(1, 1, 1, 320, 320),
	(2, 1, 2, 300, 300),
	(3, 1, 3, 260, 260),
	(4, 1, 4, 290, 290),
	(5, 1, 5, 270, 270),
	(6, 1, 6, 240, 240),
	(7, 1, 7, 220, 220),
	(8, 1, 8, 330, 330),
	(9, 1, 9, 230, 230),
	(10, 1, 10, 240, 240),
	(11, 2, 1, 230, 230),
	(12, 2, 8, 226, 226),
	(13, 2, 2, 216, 216),
	(14, 2, 4, 200, 200),
	(15, 2, 5, 190, 190),
	(16, 2, 3, 180, 180),
	(17, 2, 10, 172, 172),
	(18, 2, 6, 164, 164),
	(19, 2, 9, 154, 154),
	(20, 2, 7, 144, 144),
	(31, 3, 8, 230, 230),
	(32, 3, 1, 220, 220),
	(33, 3, 2, 206, 206),
	(34, 3, 5, 194, 194),
	(35, 3, 4, 190, 190),
	(36, 3, 10, 175, 175),
	(37, 3, 3, 170, 170),
	(38, 3, 6, 167, 167),
	(39, 3, 9, 157, 157),
	(40, 3, 7, 147, 147);

-- Dumping data for table yoke_ppsi.detail_klaim: ~5 rows (approximately)
INSERT INTO `detail_klaim` (`id_detail_klaim`, `id_klaim`, `id_detail_penerimaan`, `jenis_kerusakan`, `jumlah`, `penanggung_jawab`, `status_verifikasi`, `jumlah_terverifikasi`, `catatan_verifikasi`) VALUES
	(1, 1, 1, 'Penyok', 20, 'Perusahaan', 'Disetujui', 20, 'Sesuai pemeriksaan fisik.');

-- Dumping data for table yoke_ppsi.detail_penerimaan: ~10 rows (approximately)
INSERT INTO `detail_penerimaan` (`id_detail_penerimaan`, `id_penerimaan`, `id_detail_pengiriman`, `jumlah_diterima`, `jumlah_baik`, `kondisi`) VALUES
	(1, 1, 1, 800, 780, 'Sebagian Rusak'),
	(2, 1, 2, 700, 700, 'Baik'),
	(3, 1, 3, 500, 500, 'Baik'),
	(4, 1, 4, 500, 500, 'Baik'),
	(5, 1, 5, 400, 400, 'Baik'),
	(6, 1, 6, 300, 300, 'Baik'),
	(7, 1, 7, 300, 300, 'Baik'),
	(8, 1, 8, 200, 200, 'Baik'),
	(9, 1, 9, 150, 150, 'Baik'),
	(10, 1, 10, 150, 150, 'Baik');

-- Dumping data for table yoke_ppsi.detail_pengiriman: ~14 rows (approximately)
INSERT INTO `detail_pengiriman` (`id_detail_pengiriman`, `id_pengiriman`, `id_detail_po`, `jumlah_dikirim`) VALUES
	(1, 1, 1, 800),
	(2, 1, 2, 700),
	(3, 1, 3, 500),
	(4, 1, 4, 500),
	(5, 1, 5, 400),
	(6, 1, 6, 300),
	(7, 1, 7, 300),
	(8, 1, 8, 200),
	(9, 1, 9, 150),
	(10, 1, 10, 150);

-- Dumping data for table yoke_ppsi.detail_po: ~19 rows (approximately)
INSERT INTO `detail_po` (`id_detail_po`, `id_po`, `id_produk`, `jumlah_karton`) VALUES
	(1, 1, 1, 800),
	(2, 1, 2, 700),
	(3, 1, 3, 500),
	(4, 1, 4, 500),
	(5, 1, 5, 400),
	(6, 1, 6, 300),
	(7, 1, 7, 300),
	(8, 1, 8, 200),
	(9, 1, 9, 150),
	(10, 1, 10, 150),
	(11, 2, 7, 200),
	(12, 2, 4, 390),
	(13, 2, 9, 311),
	(14, 2, 6, 300),
	(15, 2, 10, 347),
	(16, 2, 5, 102),
	(17, 2, 3, 350);

-- Dumping data for table yoke_ppsi.distributor: ~3 rows (approximately)
INSERT INTO `distributor` (`id_distributor`, `nama`, `id_wilayah`, `kontak`, `alamat_gudang`, `nomor_mou`, `status_aktif`) VALUES
	(1, 'PT Padang Jaya Makmur', 1, '0812-1111-2222', 'Jl. Raya Padang–Bukittinggi KM 12, Padang', 'MOU/YOKE/2026/001', 1),
	(2, 'PT Pekanbaru Mandiri Sejahtera', 6, '0813-3333-4444', 'Jl. Soekarno-Hatta No. 88, Pekanbaru', 'MOU/YOKE/2026/002', 1),
	(3, 'PT Bukittinggi Prima Sentosa', 2, '0814-5555-6666', 'Jl. Ahmad Yani No. 45, Bukittinggi', 'MOU/YOKE/2026/003', 1),
	(4, 'PT Payakumbuh Sejahtera', 3, '0815-7777-8888', 'Jl. Soekarno-Hatta No. 12, Payakumbuh', 'MOU/YOKE/2026/004', 1),
	(5, 'PT Dumai Sukses Bersama', 7, '0816-9999-0000', 'Jl. Sultan Syarif Kasim No. 5, Dumai', 'MOU/YOKE/2026/005', 1),
	(6, 'PT Bangkinang Makmur', 8, '0817-2222-3333', 'Jl. Prof. M. Yamin No. 10, Bangkinang', 'MOU/YOKE/2026/006', 1);

-- Dumping data for table yoke_ppsi.failed_jobs: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.forecast: ~10 rows (approximately)
INSERT INTO `forecast` (`id_forecast`, `id_distributor`, `id_tahun_fiskal`, `periode`, `tanggal_pengajuan`, `status`, `tanggal_disetujui`, `id_penyetuju`) VALUES
	(1, 1, 3, '2026-12-01', '2026-11-20 10:00:00', 'Disetujui', '2026-11-23 09:00:00', 5),
	(2, 1, 4, '2027-02-01', '2026-12-03 02:11:58', 'Disetujui', '2026-12-03 02:12:45', 5),
	(3, 1, 4, '2027-03-01', '2026-12-03 02:16:32', 'Disetujui', '2026-12-03 02:16:46', 5);

-- Dumping data for table yoke_ppsi.foto_bukti: ~6 rows (approximately)
INSERT INTO `foto_bukti` (`id_foto`, `id_detail_klaim`, `path_berkas`, `tanggal_unggah`, `sumber`) VALUES
	(1, 1, 'klaim/bukti/klaim-1-penyok.jpg', '2026-12-12 14:05:00', 'Distributor');

-- Dumping data for table yoke_ppsi.jobs: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.job_batches: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.klaim: ~5 rows (approximately)
INSERT INTO `klaim` (`id_klaim`, `id_penerimaan`, `tanggal_pengajuan`, `status`, `tanggal_penyelesaian`, `jadwal_kunjungan`, `catatan_pengembalian`, `bentuk_penyelesaian`, `catatan_penyelesaian`) VALUES
	(1, 1, '2026-12-12 14:00:00', 'Selesai', '2026-12-18 10:00:00', '2026-12-14', NULL, 'Ganti Rugi', 'Kredit nota diterbitkan.');

-- Dumping data for table yoke_ppsi.log_aktivitas: ~75 rows (approximately)
INSERT INTO `log_aktivitas` (`id_log`, `id_pengguna`, `modul`, `aksi`, `waktu`) VALUES
	(1, 5, 'E-PO', 'Setujui Forecast FC #1', '2026-11-23 09:00:00'),
	(2, 5, 'E-PO', 'Setujui PO #1', '2026-11-28 09:00:00'),
	(3, 5, 'Kuota & Pengiriman', 'Catat Pengiriman #1', '2026-12-01 08:00:00'),
	(4, 2, 'Monitoring', 'Catat Penerimaan #1', '2026-12-12 09:30:00'),
	(5, 2, 'Klaim', 'Ajukan klaim #1', '2026-12-12 14:00:00'),
	(6, 6, 'Klaim', 'Sahkan BAK-00001', '2026-12-14 10:00:00'),
	(7, 5, 'Klaim', 'Selesaikan klaim #1', '2026-12-18 10:00:00'),
	(8, 2, 'E-PO', 'Ajukan forecast 2027-02', '2026-12-03 02:11:58'),
	(9, 5, 'E-PO', 'Setujui kuota sesuai usulan FC #2', '2026-12-03 02:12:45'),
	(10, 2, 'E-PO', 'Ajukan forecast 2027-03', '2026-12-03 02:15:31'),
	(11, 2, 'E-PO', 'Ajukan forecast 2027-03', '2026-12-03 02:16:32'),
	(12, 5, 'E-PO', 'Setujui kuota sesuai usulan FC #3', '2026-12-03 02:16:46'),
	(13, 2, 'E-PO', 'Kirim E-PO PO-YFI-2026-0001', '2026-12-03 02:21:36'),
	(14, 5, 'E-PO', 'Setujui E-PO PO-YFI-2026-0001', '2026-12-03 02:22:28');

-- Dumping data for table yoke_ppsi.migrations: ~4 rows (approximately)
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
	(1, '0001_01_01_000000_create_users_table', 1),
	(2, '0001_01_01_000001_create_cache_table', 1),
	(3, '0001_01_01_000002_create_jobs_table', 1),
	(4, '2026_11_30_000001_update_produk_and_detail_tables', 1);

-- Dumping data for table yoke_ppsi.milestone_pengiriman: ~30 rows (approximately)
INSERT INTO `milestone_pengiriman` (`id_milestone`, `id_pengiriman`, `urutan`, `nama_tahap`, `tanggal_pembaruan`, `keterangan`) VALUES
	(1, 1, 1, 'Booking Dikonfirmasi', '2026-12-01 08:00:00', 'Kontainer 20ft disiapkan'),
	(2, 1, 2, 'Muat di Pelabuhan', '2026-12-05 14:00:00', 'Stuffing selesai'),
	(3, 1, 3, 'Berangkat', '2026-12-06 06:00:00', 'Berangkat dari Tanjung Priok'),
	(4, 1, 4, 'Tiba di Tujuan', '2026-12-11 10:00:00', 'Tiba di Teluk Bayur'),
	(5, 1, 5, 'Diterima Gudang', '2026-12-12 09:00:00', 'Masuk gudang distributor');

-- Dumping data for table yoke_ppsi.password_reset_tokens: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.penerimaan_barang: ~5 rows (approximately)
INSERT INTO `penerimaan_barang` (`id_penerimaan`, `id_pengiriman`, `tanggal_terima`) VALUES
	(1, 1, '2026-12-12 09:30:00');

-- Dumping data for table yoke_ppsi.pengguna: ~7 rows (approximately)
INSERT INTO `pengguna` (`id_pengguna`, `nama`, `email`, `kata_sandi`, `id_peran`, `status_aktif`, `id_distributor`) VALUES
	(1, 'Admin Yoke', 'admin@yoke.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, 1, NULL),
	(2, 'Budi Santoso', 'budi@padangjaya.test', '$2y$12$YmFIilS5Szh6u5GjAA6N0OTMa.1Y8CPIc9nnBs7b/qfX8mxSIoALy', 2, 1, 1),
	(3, 'Siti Rahayu', 'siti@pekanbarumandiri.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 1, 2),
	(4, 'Ahmad Fauzi', 'ahmad@bukittinggiprima.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 1, 3),
	(5, 'Dewi Lestari', 'dewi@yoke.test', '$2y$12$gufpWv9fjAAzJ2.L80JoWeykGJ0J2HKe7AtSI9M3c5SVYrwB2vj/e', 3, 1, NULL),
	(6, 'Farhan Fitrahadi', 'farhan@yoke.test', '$2y$12$sd7Bm6z96fDvusLf2i8eXeQu22gfNVio6NqbCqpz57v7sLvSG/j5q', 4, 1, NULL),
	(7, 'Rina Marlina', 'rina@yoke.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 4, 1, NULL);

-- Dumping data for table yoke_ppsi.pengiriman: ~7 rows (approximately)
INSERT INTO `pengiriman` (`id_pengiriman`, `id_po`, `nomor_kontainer`, `nama_vessel`, `eta_awal`, `eta_terkini`, `status`) VALUES
	(1, 1, 'CONT-2026-1201', 'MV Padang Jaya', '2026-12-10', '2026-12-12', 'Diterima');

-- Dumping data for table yoke_ppsi.peran: ~4 rows (approximately)
INSERT INTO `peran` (`id_peran`, `nama_peran`, `deskripsi`) VALUES
	(1, 'Admin', 'Mengelola akun dan data acuan'),
	(2, 'Distributor', 'Mengajukan forecast dan PO serta melaporkan penerimaan, penjualan, dan stok'),
	(3, 'Logistik Pusat', 'Memeriksa forecast, PO, pengiriman, dan klaim'),
	(4, 'SAM', 'Mengesahkan berita acara kerusakan');

-- Dumping data for table yoke_ppsi.produk: ~10 rows (approximately)
INSERT INTO `produk` (`id_produk`, `kode_sku`, `nama_produk`, `harga`, `karton_per_kontainer`, `kategori`, `gambar_produk`) VALUES
	(1, 'YK-CHOCO-001', 'Yoke Choco Milk 250ml', 25000.00, 1200, 'Susu UHT', NULL),
	(2, 'YK-STRAW-002', 'Yoke Strawberry Milk 250ml', 25000.00, 1200, 'Susu UHT', NULL),
	(3, 'YK-VANILA-003', 'Yoke Vanilla Milk 250ml', 25000.00, 1200, 'Susu UHT', NULL),
	(4, 'YK-COFFEE-004', 'Yoke Coffee Latte 250ml', 32000.00, 1000, 'Kopi', NULL),
	(5, 'YK-TEA-005', 'Yoke Lemon Tea 350ml', 22000.00, 1400, 'Teh', NULL),
	(6, 'YK-MOCHA-006', 'Yoke Mocha Milk 250ml', 28000.00, 1200, 'Susu UHT', NULL),
	(7, 'YK-CAPPU-007', 'Yoke Cappuccino 250ml', 35000.00, 1000, 'Kopi', NULL),
	(8, 'YK-GREEN-008', 'Yoke Green Tea 350ml', 22000.00, 1400, 'Teh', NULL),
	(9, 'YK-MANGO-009', 'Yoke Mango Juice 250ml', 24000.00, 1200, 'Jus', NULL),
	(10, 'YK-ORANGE-010', 'Yoke Orange Juice 250ml', 24000.00, 1200, 'Jus', NULL);

-- Dumping data for table yoke_ppsi.purchase_order: ~8 rows (approximately)
INSERT INTO `purchase_order` (`id_po`, `nomor_po`, `id_forecast`, `tanggal_pengajuan`, `status`, `tanggal_disetujui`, `id_penyetuju`) VALUES
	(1, 'PO-2026-12-0001', 1, '2026-11-25 10:00:00', 'Disetujui', '2026-11-28 09:00:00', 5),
	(2, 'PO-YFI-2026-0001', 3, '2026-12-03 02:21:36', 'Disetujui', '2026-12-03 02:22:28', 5);

-- Dumping data for table yoke_ppsi.sell_in: ~22 rows (approximately)

-- Dumping data for table yoke_ppsi.sell_out: ~33 rows (approximately)
INSERT INTO `sell_out` (`id_sell_out`, `id_distributor`, `id_produk`, `kanal`, `jumlah`, `tanggal`) VALUES
	(1, 1, 1, 'Retail', 200, '2024-02-15'),
	(2, 1, 2, 'Retail', 180, '2024-02-15'),
	(3, 1, 3, 'Retail', 150, '2024-02-15'),
	(4, 1, 4, 'Retail', 170, '2024-02-15'),
	(5, 1, 5, 'Retail', 160, '2024-02-15'),
	(6, 1, 6, 'Retail', 140, '2024-02-15'),
	(7, 1, 7, 'Retail', 120, '2024-02-15'),
	(8, 1, 8, 'Retail', 190, '2024-02-15'),
	(9, 1, 9, 'Retail', 130, '2024-02-15'),
	(10, 1, 10, 'Retail', 145, '2024-02-15'),
	(11, 1, 1, 'General Trade', 250, '2025-02-15'),
	(12, 1, 2, 'General Trade', 240, '2025-02-15'),
	(13, 1, 3, 'General Trade', 200, '2025-02-15'),
	(14, 1, 4, 'General Trade', 220, '2025-02-15'),
	(15, 1, 5, 'General Trade', 210, '2025-02-15'),
	(16, 1, 6, 'General Trade', 180, '2025-02-15'),
	(17, 1, 7, 'General Trade', 160, '2025-02-15'),
	(18, 1, 8, 'General Trade', 250, '2025-02-15'),
	(19, 1, 9, 'General Trade', 170, '2025-02-15'),
	(20, 1, 10, 'General Trade', 190, '2025-02-15'),
	(21, 1, 1, 'Modern Trade', 300, '2026-02-15'),
	(22, 1, 2, 'Modern Trade', 300, '2026-02-15'),
	(23, 1, 3, 'Modern Trade', 250, '2026-02-15'),
	(24, 1, 4, 'Modern Trade', 280, '2026-02-15'),
	(25, 1, 5, 'Modern Trade', 260, '2026-02-15'),
	(26, 1, 6, 'Modern Trade', 230, '2026-02-15'),
	(27, 1, 7, 'Modern Trade', 200, '2026-02-15'),
	(28, 1, 8, 'Modern Trade', 310, '2026-02-15'),
	(29, 1, 9, 'Modern Trade', 210, '2026-02-15'),
	(30, 1, 10, 'Modern Trade', 240, '2026-02-15'),
	(31, 1, 1, 'Retail', 190, '2024-03-15'),
	(32, 1, 2, 'Retail', 170, '2024-03-15'),
	(33, 1, 3, 'Retail', 140, '2024-03-15'),
	(34, 1, 4, 'Retail', 160, '2024-03-15'),
	(35, 1, 1, 'General Trade', 240, '2025-03-15'),
	(36, 1, 2, 'General Trade', 230, '2025-03-15'),
	(37, 1, 3, 'General Trade', 190, '2025-03-15'),
	(38, 1, 4, 'General Trade', 210, '2025-03-15'),
	(39, 1, 1, 'Modern Trade', 290, '2026-03-15'),
	(40, 1, 2, 'Modern Trade', 290, '2026-03-15'),
	(41, 1, 3, 'Modern Trade', 240, '2026-03-15'),
	(42, 1, 4, 'Modern Trade', 270, '2026-03-15'),
	(43, 1, 5, 'Modern Trade', 240, '2026-03-15'),
	(44, 1, 6, 'Modern Trade', 200, '2026-03-15'),
	(45, 1, 7, 'Modern Trade', 180, '2026-03-15'),
	(46, 1, 1, 'Retail', 280, '2026-10-10'),
	(47, 1, 2, 'Retail', 260, '2026-10-10'),
	(48, 1, 3, 'Retail', 220, '2026-10-10'),
	(49, 1, 4, 'Retail', 250, '2026-10-10'),
	(50, 1, 5, 'Retail', 230, '2026-10-10'),
	(51, 1, 6, 'Retail', 200, '2026-10-10'),
	(52, 1, 7, 'Retail', 180, '2026-10-10'),
	(53, 1, 8, 'Retail', 290, '2026-10-10'),
	(54, 1, 9, 'Retail', 190, '2026-10-10'),
	(55, 1, 10, 'Retail', 200, '2026-10-10'),
	(56, 1, 1, 'General Trade', 300, '2026-11-10'),
	(57, 1, 2, 'General Trade', 280, '2026-11-10'),
	(58, 1, 3, 'General Trade', 240, '2026-11-10'),
	(59, 1, 4, 'General Trade', 270, '2026-11-10'),
	(60, 1, 5, 'General Trade', 250, '2026-11-10'),
	(61, 1, 6, 'General Trade', 220, '2026-11-10'),
	(62, 1, 7, 'General Trade', 200, '2026-11-10'),
	(63, 1, 8, 'General Trade', 310, '2026-11-10'),
	(64, 1, 9, 'General Trade', 210, '2026-11-10'),
	(65, 1, 10, 'General Trade', 220, '2026-11-10'),
	(66, 1, 1, 'Modern Trade', 320, '2026-12-10'),
	(67, 1, 2, 'Modern Trade', 300, '2026-12-10'),
	(68, 1, 3, 'Modern Trade', 260, '2026-12-10'),
	(69, 1, 4, 'Modern Trade', 290, '2026-12-10'),
	(70, 1, 5, 'Modern Trade', 270, '2026-12-10'),
	(71, 1, 6, 'Modern Trade', 240, '2026-12-10'),
	(72, 1, 7, 'Modern Trade', 220, '2026-12-10'),
	(73, 1, 8, 'Modern Trade', 330, '2026-12-10'),
	(74, 1, 9, 'Modern Trade', 230, '2026-12-10'),
	(75, 1, 10, 'Modern Trade', 240, '2026-12-10'),
	(76, 2, 1, 'Retail', 150, '2024-02-15'),
	(77, 2, 2, 'Retail', 130, '2024-02-15'),
	(78, 2, 3, 'Retail', 100, '2024-02-15'),
	(79, 2, 4, 'Retail', 120, '2024-02-15'),
	(80, 2, 5, 'Retail', 110, '2024-02-15'),
	(81, 2, 6, 'Retail', 90, '2024-02-15'),
	(82, 2, 7, 'Retail', 80, '2024-02-15'),
	(83, 2, 8, 'Retail', 140, '2024-02-15'),
	(84, 2, 9, 'Retail', 95, '2024-02-15'),
	(85, 2, 10, 'Retail', 105, '2024-02-15'),
	(86, 2, 1, 'General Trade', 200, '2025-02-15'),
	(87, 2, 2, 'General Trade', 180, '2025-02-15'),
	(88, 2, 3, 'General Trade', 150, '2025-02-15'),
	(89, 2, 4, 'General Trade', 170, '2025-02-15'),
	(90, 2, 5, 'General Trade', 160, '2025-02-15'),
	(91, 2, 6, 'General Trade', 140, '2025-02-15'),
	(92, 2, 7, 'General Trade', 120, '2025-02-15'),
	(93, 2, 8, 'General Trade', 190, '2025-02-15'),
	(94, 2, 9, 'General Trade', 145, '2025-02-15'),
	(95, 2, 10, 'General Trade', 155, '2025-02-15'),
	(96, 2, 1, 'Modern Trade', 250, '2026-02-15'),
	(97, 2, 2, 'Modern Trade', 220, '2026-02-15'),
	(98, 2, 3, 'Modern Trade', 190, '2026-02-15'),
	(99, 2, 4, 'Modern Trade', 210, '2026-02-15'),
	(100, 2, 5, 'Modern Trade', 200, '2026-02-15'),
	(101, 2, 6, 'Modern Trade', 180, '2026-02-15'),
	(102, 2, 7, 'Modern Trade', 160, '2026-02-15'),
	(103, 2, 8, 'Modern Trade', 240, '2026-02-15'),
	(104, 2, 9, 'Modern Trade', 185, '2026-02-15'),
	(105, 2, 10, 'Modern Trade', 195, '2026-02-15');

-- Dumping data for table yoke_ppsi.sessions: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.stok_gudang: ~24 rows (approximately)

-- Dumping data for table yoke_ppsi.tahun_fiskal: ~3 rows (approximately)
INSERT INTO `tahun_fiskal` (`id_tahun_fiskal`, `tanggal_mulai`, `tanggal_selesai`, `status`) VALUES
	(1, '2024-01-01', '2024-12-31', 'Ditutup'),
	(2, '2025-01-01', '2025-12-31', 'Ditutup'),
	(3, '2026-01-01', '2026-12-31', 'Aktif'),
	(4, '2027-01-01', '2027-12-31', 'Aktif');

-- Dumping data for table yoke_ppsi.users: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.wilayah: ~4 rows (approximately)
INSERT INTO `wilayah` (`id_wilayah`, `nama_wilayah`) VALUES
	(1, 'Padang'),
	(2, 'Bukittinggi'),
	(3, 'Payakumbuh'),
	(4, 'Solok'),
	(5, 'Pariaman'),
	(6, 'Pekanbaru'),
	(7, 'Dumai'),
	(8, 'Bangkinang'),
	(9, 'Siak'),
	(10, 'Rengat');

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;
