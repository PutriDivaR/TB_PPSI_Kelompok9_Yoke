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
	(1, 1, 'BAK-00001', 6, '2026-10-30 10:00:00', 'klaim/tanda-tangan/bak-00001.png', 'Disahkan'),
	(2, 3, 'BAK-00002', 6, '2026-10-29 15:00:00', 'klaim/tanda-tangan/bak-00002.png', 'Disahkan');

-- Dumping data for table yoke_ppsi.cache: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.cache_locks: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.detail_forecast: ~27 rows (approximately)
INSERT INTO `detail_forecast` (`id_detail_forecast`, `id_forecast`, `id_produk`, `jumlah_karton`, `jumlah_disetujui`) VALUES
	(1, 1, 1, 3, 3),
	(2, 1, 2, 2, 2),
	(3, 2, 1, 2, 2),
	(4, 2, 4, 1, 1),
	(5, 3, 3, 2, NULL),
	(6, 3, 5, 1, NULL),
	(7, 4, 2, 4, 4),
	(8, 4, 3, 2, 2),
	(9, 5, 1, 3, 3),
	(10, 5, 3, 1, 1),
	(11, 6, 4, 2, 2),
	(12, 6, 5, 2, 2),
	(13, 7, 1, 2, 2),
	(14, 7, 5, 2, 2),
	(15, 8, 1, 3, NULL),
	(16, 8, 5, 1, NULL),
	(17, 9, 1, 800, 800),
	(18, 9, 4, 200, 200),
	(19, 9, 2, 200, 200),
	(20, 9, 5, 200, 200),
	(21, 9, 3, 189, 189),
	(22, 10, 6, 102, 102),
	(23, 10, 1, 700, 700),
	(24, 10, 4, 317, 317),
	(25, 10, 2, 334, 334),
	(26, 10, 5, 367, 367),
	(27, 10, 3, 334, 334);

-- Dumping data for table yoke_ppsi.detail_klaim: ~5 rows (approximately)
INSERT INTO `detail_klaim` (`id_detail_klaim`, `id_klaim`, `id_detail_penerimaan`, `jenis_kerusakan`, `jumlah`, `penanggung_jawab`, `status_verifikasi`, `jumlah_terverifikasi`, `catatan_verifikasi`) VALUES
	(1, 1, 1, 'Penyok', 35, 'Perusahaan', 'Disetujui', 35, 'Sesuai hasil pemeriksaan fisik.'),
	(2, 2, 4, 'Bocor', 10, 'Perusahaan', 'Menunggu Verifikasi', NULL, NULL),
	(3, 3, 6, 'Basah', 20, 'Perusahaan', 'Disetujui', 20, NULL),
	(4, 4, 7, 'Penyok', 20, 'Perusahaan', 'Ditolak', 15, '5 karton penyok ringan, masih layak jual.'),
	(5, 5, 10, 'Kurang Jumlah', 50, 'Perusahaan', 'Menunggu Verifikasi', NULL, NULL);

-- Dumping data for table yoke_ppsi.detail_penerimaan: ~10 rows (approximately)
INSERT INTO `detail_penerimaan` (`id_detail_penerimaan`, `id_penerimaan`, `id_detail_pengiriman`, `jumlah_diterima`, `jumlah_baik`, `kondisi`) VALUES
	(1, 1, 1, 3595, 3560, 'Sebagian Rusak'),
	(2, 1, 2, 2400, 2400, 'Baik'),
	(3, 2, 3, 2400, 2400, 'Baik'),
	(4, 2, 4, 1000, 990, 'Sebagian Rusak'),
	(5, 3, 5, 4800, 4800, 'Baik'),
	(6, 3, 6, 2400, 2380, 'Sebagian Rusak'),
	(7, 4, 7, 3600, 3580, 'Sebagian Rusak'),
	(8, 4, 8, 1200, 1200, 'Baik'),
	(9, 5, 11, 2400, 2400, 'Baik'),
	(10, 5, 12, 2800, 2750, 'Sebagian Rusak');

-- Dumping data for table yoke_ppsi.detail_pengiriman: ~12 rows (approximately)
INSERT INTO `detail_pengiriman` (`id_detail_pengiriman`, `id_pengiriman`, `id_detail_po`, `jumlah_dikirim`) VALUES
	(1, 1, 1, 3600),
	(2, 1, 2, 2400),
	(3, 2, 3, 2400),
	(4, 2, 4, 1000),
	(5, 3, 5, 4800),
	(6, 3, 6, 2400),
	(7, 4, 7, 3600),
	(8, 4, 8, 1200),
	(9, 5, 9, 2000),
	(10, 5, 10, 2800),
	(11, 6, 11, 2400),
	(12, 6, 12, 2800),
	(13, 7, 3, 2),
	(14, 7, 4, 1);

-- Dumping data for table yoke_ppsi.detail_po: ~18 rows (approximately)
INSERT INTO `detail_po` (`id_detail_po`, `id_po`, `id_produk`, `jumlah_karton`) VALUES
	(1, 1, 1, 3),
	(2, 1, 2, 2),
	(3, 2, 1, 2),
	(4, 2, 4, 1),
	(5, 3, 2, 4),
	(6, 3, 3, 2),
	(7, 4, 1, 3),
	(8, 4, 3, 1),
	(9, 5, 4, 2),
	(10, 5, 5, 2),
	(11, 6, 1, 2),
	(12, 6, 5, 2),
	(13, 7, 1, 600),
	(14, 7, 2, 334),
	(15, 7, 3, 334),
	(16, 7, 4, 317),
	(17, 7, 5, 367),
	(18, 7, 6, 102),
	(19, 8, 1, 100);

-- Dumping data for table yoke_ppsi.distributor: ~3 rows (approximately)
INSERT INTO `distributor` (`id_distributor`, `nama`, `id_wilayah`, `kontak`, `alamat_gudang`, `nomor_mou`, `status_aktif`) VALUES
	(1, 'PT Padang Jaya Makmur', 1, '0812-1111-2222', 'Jl. Raya Padang–Bukittinggi KM 12, Padang', 'MOU/YOKE/2026/001', 1),
	(2, 'PT Pekanbaru Mandiri Sejahtera', 2, '0813-3333-4444', 'Jl. Soekarno-Hatta No. 88, Pekanbaru', 'MOU/YOKE/2026/002', 1),
	(3, 'PT Bukittinggi Prima Sentosa', 1, '0814-5555-6666', 'Jl. Ahmad Yani No. 45, Bukittinggi', 'MOU/YOKE/2026/003', 1);

-- Dumping data for table yoke_ppsi.failed_jobs: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.forecast: ~9 rows (approximately)
INSERT INTO `forecast` (`id_forecast`, `id_distributor`, `id_tahun_fiskal`, `periode`, `tanggal_pengajuan`, `status`, `tanggal_disetujui`, `id_penyetuju`) VALUES
	(1, 1, 2, '2026-10-01', '2026-09-22 10:00:00', 'Disetujui', '2026-09-25 09:30:00', 5),
	(2, 1, 2, '2026-11-01', '2026-10-25 10:00:00', 'Disetujui', '2026-10-28 11:00:00', 5),
	(3, 1, 2, '2026-12-01', '2026-12-01 08:00:00', 'Diajukan', NULL, NULL),
	(4, 2, 2, '2026-10-01', '2026-09-23 10:00:00', 'Disetujui', '2026-09-26 10:00:00', 5),
	(5, 2, 2, '2026-11-01', '2026-10-24 10:00:00', 'Disetujui', '2026-10-27 14:00:00', 5),
	(6, 2, 2, '2026-12-01', '2026-11-18 10:00:00', 'Disetujui', '2026-11-20 10:00:00', 5),
	(7, 3, 2, '2026-11-01', '2026-10-26 10:00:00', 'Disetujui', '2026-10-29 10:00:00', 5),
	(8, 3, 2, '2026-12-01', '2026-12-01 09:00:00', 'Diajukan', NULL, NULL),
	(9, 1, 3, '2027-02-01', '2026-11-28 10:40:54', 'Disetujui', '2026-11-28 10:42:13', 5),
	(10, 1, 3, '2027-01-01', '2026-11-30 17:30:12', 'Disetujui', '2026-11-30 17:31:45', 5);

-- Dumping data for table yoke_ppsi.foto_bukti: ~6 rows (approximately)
INSERT INTO `foto_bukti` (`id_foto`, `id_detail_klaim`, `path_berkas`, `tanggal_unggah`, `sumber`) VALUES
	(1, 1, 'klaim/bukti/klaim-1-penyok.jpg', '2026-10-29 14:05:00', 'Distributor'),
	(2, 2, 'klaim/bukti/klaim-2-bocor.jpg', '2026-11-24 15:05:00', 'Distributor'),
	(3, 3, 'klaim/bukti/klaim-3-basah.jpg', '2026-10-27 16:05:00', 'Distributor'),
	(4, 3, 'klaim/bukti/sam-klaim-3.jpg', '2026-10-28 10:00:00', 'SAM'),
	(5, 4, 'klaim/bukti/klaim-4-penyok.jpg', '2026-11-19 11:05:00', 'Distributor'),
	(6, 5, 'klaim/bukti/klaim-5-kurang.jpg', '2026-11-30 09:05:00', 'Distributor');

-- Dumping data for table yoke_ppsi.jobs: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.job_batches: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.klaim: ~5 rows (approximately)
INSERT INTO `klaim` (`id_klaim`, `id_penerimaan`, `tanggal_pengajuan`, `status`, `tanggal_penyelesaian`, `jadwal_kunjungan`, `catatan_pengembalian`, `bentuk_penyelesaian`, `catatan_penyelesaian`) VALUES
	(1, 1, '2026-10-29 14:00:00', 'Selesai', '2026-11-05 10:00:00', '2026-10-30', NULL, 'Ganti Rugi', 'Kredit nota diterbitkan ke distributor.'),
	(2, 2, '2026-11-24 15:00:00', 'Menunggu Verifikasi SAM', NULL, '2026-11-27', NULL, NULL, NULL),
	(3, 3, '2026-10-27 16:00:00', 'Diteruskan ke Logistik', NULL, '2026-10-28', NULL, NULL, NULL),
	(4, 4, '2026-11-19 11:00:00', 'Dikembalikan', NULL, NULL, 'Mohon lampirkan foto close-up 5 karton yang disengketakan dan surat jalan asli.', NULL, NULL),
	(5, 5, '2026-11-30 09:00:00', 'Menunggu Verifikasi SAM', NULL, NULL, NULL, NULL, NULL);

-- Dumping data for table yoke_ppsi.log_aktivitas: ~69 rows (approximately)
INSERT INTO `log_aktivitas` (`id_log`, `id_pengguna`, `modul`, `aksi`, `waktu`) VALUES
	(1, 1, 'Autentikasi', 'Login', '2026-09-24 08:00:00'),
	(2, 5, 'E-PO', 'Setujui Forecast', '2026-09-25 09:30:00'),
	(3, 5, 'E-PO', 'Setujui Forecast', '2026-09-26 10:00:00'),
	(4, 5, 'E-PO', 'Setujui PO', '2026-10-02 09:00:00'),
	(5, 5, 'Kuota & Pengiriman', 'Catat Pengiriman', '2026-10-02 11:00:00'),
	(6, 5, 'Kuota & Pengiriman', 'Catat Pengiriman', '2026-10-03 09:00:00'),
	(7, 3, 'Autentikasi', 'Login', '2026-10-20 08:00:00'),
	(8, 3, 'Monitoring', 'Catat Penerimaan', '2026-10-20 08:30:00'),
	(9, 2, 'Autentikasi', 'Login', '2026-10-22 08:30:00'),
	(10, 2, 'Monitoring', 'Catat Penerimaan', '2026-10-22 09:30:00'),
	(11, 3, 'Klaim', 'Ajukan klaim #3', '2026-10-27 16:00:00'),
	(12, 6, 'Klaim', 'Jadwalkan kunjungan klaim #3', '2026-10-28 09:00:00'),
	(13, 6, 'Klaim', 'Verifikasi fisik klaim #3', '2026-10-28 10:00:00'),
	(14, 2, 'Klaim', 'Ajukan klaim #1', '2026-10-29 14:00:00'),
	(15, 6, 'Klaim', 'Sahkan BAK-00002', '2026-10-29 15:00:00'),
	(16, 5, 'E-PO', 'Setujui PO', '2026-10-29 09:00:00'),
	(17, 6, 'Klaim', 'Sahkan BAK-00001', '2026-10-30 10:00:00'),
	(18, 5, 'E-PO', 'Setujui PO', '2026-10-30 09:00:00'),
	(19, 5, 'Pelaporan', 'Catat stok gudang', '2026-10-31 16:00:00'),
	(20, 5, 'E-PO', 'Setujui PO', '2026-10-31 10:00:00'),
	(21, 5, 'Klaim', 'Selesaikan klaim #1', '2026-11-05 10:00:00'),
	(22, 5, 'Kuota & Pengiriman', 'Catat Pengiriman', '2026-11-10 15:00:00'),
	(23, 3, 'Monitoring', 'Catat Penerimaan', '2026-11-12 14:30:00'),
	(24, 5, 'Kuota & Pengiriman', 'Catat Pengiriman', '2026-11-15 10:00:00'),
	(25, 2, 'Monitoring', 'Catat Penerimaan', '2026-11-17 10:30:00'),
	(26, 3, 'Klaim', 'Ajukan klaim #4', '2026-11-19 11:00:00'),
	(27, 6, 'Klaim', 'Kembalikan klaim #4 ke distributor', '2026-11-19 15:00:00'),
	(28, 5, 'Kuota & Pengiriman', 'Catat milestone pengiriman', '2026-11-20 08:00:00'),
	(29, 5, 'E-PO', 'Setujui PO', '2026-11-22 10:00:00'),
	(30, 4, 'Monitoring', 'Catat Penerimaan', '2026-11-23 11:30:00'),
	(31, 2, 'Klaim', 'Ajukan klaim #2', '2026-11-24 15:00:00'),
	(32, 6, 'Klaim', 'Jadwalkan kunjungan klaim #2', '2026-11-27 09:00:00'),
	(33, 4, 'Klaim', 'Ajukan klaim #5', '2026-11-30 09:00:00'),
	(34, 5, 'Kuota & Pengiriman', 'Catat Pengiriman', '2026-11-30 09:00:00'),
	(35, 1, 'Master Produk', 'Tambah', '2026-11-30 10:00:00'),
	(36, 1, 'Master Distributor', 'Ubah', '2026-11-30 11:00:00'),
	(37, 5, 'Pelaporan', 'Catat Sell-Out', '2026-11-30 14:00:00'),
	(38, 5, 'Pelaporan', 'Catat stok gudang', '2026-11-30 15:00:00'),
	(39, 2, 'E-PO', 'Ajukan Forecast', '2026-12-01 08:00:00'),
	(40, 2, 'Autentikasi', 'Login', '2026-11-28 10:29:28'),
	(41, 2, 'E-PO', 'Ajukan forecast 2027-02', '2026-11-28 10:40:54'),
	(42, 2, 'Autentikasi', 'Logout', '2026-11-28 10:41:10'),
	(43, 5, 'Autentikasi', 'Login', '2026-11-28 10:41:43'),
	(44, 5, 'E-PO', 'Setujui kuota sesuai usulan FC #9', '2026-11-28 10:42:13'),
	(45, 5, 'Autentikasi', 'Logout', '2026-11-28 10:42:24'),
	(46, 2, 'Autentikasi', 'Login', '2026-11-28 10:42:38'),
	(47, 1, 'Autentikasi', 'Login', '2026-11-30 13:45:56'),
	(48, 1, 'Autentikasi', 'Logout', '2026-11-30 13:49:33'),
	(49, 1, 'Autentikasi', 'Login', '2026-11-30 13:51:12'),
	(50, 1, 'Autentikasi', 'Logout', '2026-11-30 13:53:48'),
	(51, 2, 'Autentikasi', 'Login', '2026-11-30 13:54:05'),
	(52, 2, 'Autentikasi', 'Logout', '2026-11-30 14:04:44'),
	(53, 1, 'Autentikasi', 'Login', '2026-11-30 14:05:03'),
	(54, 1, 'Autentikasi', 'Logout', '2026-11-30 14:11:44'),
	(55, 2, 'Autentikasi', 'Login', '2026-11-30 14:11:56'),
	(56, 5, 'Autentikasi', 'Login', '2026-11-30 14:32:05'),
	(57, 5, 'Autentikasi', 'Logout', '2026-11-30 14:36:51'),
	(58, 2, 'Autentikasi', 'Login', '2026-11-30 14:37:04'),
	(59, 2, 'Autentikasi', 'Logout', '2026-11-30 14:48:17'),
	(60, 1, 'Autentikasi', 'Login', '2026-11-30 14:48:57'),
	(61, 1, 'Master Produk (SKU)', 'Tambah', '2026-11-30 14:50:28'),
	(62, 1, 'Autentikasi', 'Logout', '2026-11-30 14:50:44'),
	(63, 2, 'Autentikasi', 'Login', '2026-11-30 14:51:18'),
	(64, 2, 'E-PO', 'Ajukan forecast 2027-01', '2026-11-30 17:30:12'),
	(65, 5, 'Autentikasi', 'Login', '2026-11-30 17:30:50'),
	(66, 5, 'E-PO', 'Setujui kuota sesuai usulan FC #10', '2026-11-30 17:31:45'),
	(67, 2, 'E-PO', 'Kirim E-PO PO-YFI-2026-0001', '2026-11-30 17:33:27'),
	(68, 5, 'E-PO', 'Setujui E-PO PO-YFI-2026-0001', '2026-11-30 17:34:25'),
	(69, 2, 'E-PO', 'Simpan draft E-PO PO-YFI-2026-0002', '2026-11-30 17:35:12'),
	(70, 2, 'Autentikasi', 'Login', '2026-12-01 00:23:23'),
	(71, 5, 'Autentikasi', 'Login', '2026-12-01 00:26:04'),
	(72, 5, 'Autentikasi', 'Login', '2026-12-02 11:59:03'),
	(73, 2, 'Autentikasi', 'Login', '2026-12-02 12:00:05'),
	(74, 2, 'Profil Pengguna', 'Ubah', '2026-12-02 12:00:23'),
	(75, 5, 'Profil Pengguna', 'Ubah', '2026-12-02 12:00:43');

-- Dumping data for table yoke_ppsi.migrations: ~0 rows (approximately)
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
	(1, '0001_01_01_000000_create_users_table', 1),
	(2, '0001_01_01_000001_create_cache_table', 1),
	(3, '0001_01_01_000002_create_jobs_table', 1),
	(4, '2026_11_30_000001_update_produk_and_detail_tables', 1);

-- Dumping data for table yoke_ppsi.milestone_pengiriman: ~28 rows (approximately)
INSERT INTO `milestone_pengiriman` (`id_milestone`, `id_pengiriman`, `urutan`, `nama_tahap`, `tanggal_pembaruan`, `keterangan`) VALUES
	(1, 1, 1, 'Container Booked', '2026-10-15 08:00:00', 'Kontainer 20ft disiapkan di pelabuhan muat'),
	(2, 1, 2, 'Loaded at Port', '2026-10-17 14:00:00', 'Stuffing selesai, segel terpasang'),
	(3, 1, 3, 'Departed', '2026-10-18 06:00:00', 'Berangkat dari Pelabuhan Tanjung Priok'),
	(4, 1, 4, 'Arrived at Destination', '2026-10-21 10:00:00', 'Tiba di Pelabuhan Teluk Bayur, Padang'),
	(5, 1, 5, 'Delivered to Warehouse', '2026-10-22 09:00:00', 'Barang masuk gudang distributor'),
	(6, 2, 1, 'Container Booked', '2026-11-10 08:00:00', 'Kontainer disiapkan'),
	(7, 2, 2, 'Loaded at Port', '2026-11-12 13:00:00', 'Stuffing selesai'),
	(8, 2, 3, 'Departed', '2026-11-13 05:00:00', 'Berangkat dari Tanjung Priok'),
	(9, 2, 4, 'Arrived at Destination', '2026-11-16 11:00:00', 'Tiba di Teluk Bayur'),
	(10, 2, 5, 'Delivered to Warehouse', '2026-11-17 10:00:00', 'Diterima gudang distributor'),
	(11, 3, 1, 'Container Booked', '2026-10-13 09:00:00', 'Kontainer disiapkan'),
	(12, 3, 2, 'Loaded at Port', '2026-10-15 15:00:00', 'Stuffing selesai'),
	(13, 3, 3, 'Departed', '2026-10-16 07:00:00', 'Berangkat dari Tanjung Priok'),
	(14, 3, 4, 'Arrived at Destination', '2026-10-19 09:00:00', 'Tiba di Pelabuhan Dumai, Riau'),
	(15, 3, 5, 'Delivered to Warehouse', '2026-10-20 08:00:00', 'Diterima gudang distributor'),
	(16, 4, 1, 'Container Booked', '2026-11-05 09:00:00', 'Kontainer disiapkan'),
	(17, 4, 2, 'Loaded at Port', '2026-11-07 14:00:00', 'Stuffing selesai'),
	(18, 4, 3, 'Departed', '2026-11-08 06:00:00', 'Berangkat dari Tanjung Priok'),
	(19, 4, 4, 'Arrived at Destination', '2026-11-11 10:00:00', 'Tiba di Dumai'),
	(20, 4, 5, 'Delivered to Warehouse', '2026-11-12 14:00:00', 'Diterima gudang distributor'),
	(21, 5, 1, 'Container Booked', '2026-11-30 09:00:00', 'Kontainer disiapkan'),
	(22, 5, 2, 'Loaded at Port', '2026-12-02 15:00:00', 'Stuffing selesai'),
	(23, 5, 3, 'Departed', '2026-12-03 07:00:00', 'Berangkat dari Tanjung Priok menuju Dumai'),
	(24, 6, 1, 'Container Booked', '2026-11-15 10:00:00', 'Kontainer disiapkan'),
	(25, 6, 2, 'Loaded at Port', '2026-11-17 14:00:00', 'Stuffing selesai'),
	(26, 6, 3, 'Departed', '2026-11-18 06:00:00', 'Berangkat dari Tanjung Priok'),
	(27, 6, 4, 'Arrived at Destination', '2026-11-22 09:00:00', 'Tiba di Teluk Bayur'),
	(28, 6, 5, 'Delivered to Warehouse', '2026-11-23 11:00:00', 'Diterima gudang distributor'),
	(29, 5, 4, 'Tiba di Pelabuhan Tujuan', '2026-11-30 14:33:00', NULL),
	(30, 7, 1, 'Booking Dikonfirmasi', '2026-11-30 14:36:43', 'Jadwal dan nomor kontainer telah didaftarkan oleh Logistik Pusat.');

-- Dumping data for table yoke_ppsi.password_reset_tokens: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.penerimaan_barang: ~5 rows (approximately)
INSERT INTO `penerimaan_barang` (`id_penerimaan`, `id_pengiriman`, `tanggal_terima`) VALUES
	(1, 1, '2026-10-22 09:30:00'),
	(2, 2, '2026-11-17 10:30:00'),
	(3, 3, '2026-10-20 08:30:00'),
	(4, 4, '2026-11-12 14:30:00'),
	(5, 6, '2026-11-23 11:30:00');

-- Dumping data for table yoke_ppsi.pengguna: ~7 rows (approximately)
INSERT INTO `pengguna` (`id_pengguna`, `nama`, `email`, `kata_sandi`, `id_peran`, `status_aktif`, `id_distributor`) VALUES
	(1, 'Admin Yoke', 'admin@yoke.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, 1, NULL),
	(2, 'Budi Santoso', 'budi@padangjaya.test', '$2y$12$YmFIilS5Szh6u5GjAA6N0OTMa.1Y8CPIc9nnBs7b/qfX8mxSIoALy', 2, 1, 1),
	(3, 'Siti Rahayu', 'siti@pekanbarumandiri.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 1, 2),
	(4, 'Ahmad Fauzi', 'ahmad@bukittinggiprima.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 1, 3),
	(5, 'Dewi Lestari', 'dewi@yoke.test', '$2y$12$gufpWv9fjAAzJ2.L80JoWeykGJ0J2HKe7AtSI9M3c5SVYrwB2vj/e', 3, 1, NULL),
	(6, 'Farhan Fitrahadi', 'farhan@yoke.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 4, 1, NULL),
	(7, 'Rina Marlina', 'rina@yoke.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 4, 1, NULL);

-- Dumping data for table yoke_ppsi.pengiriman: ~7 rows (approximately)
INSERT INTO `pengiriman` (`id_pengiriman`, `id_po`, `nomor_kontainer`, `nama_vessel`, `eta_awal`, `eta_terkini`, `status`) VALUES
	(1, 1, 'CONT-2026-1001', 'MV Padang Jaya', '2026-10-20', '2026-10-22', 'Diterima'),
	(2, 2, 'CONT-2026-1101', 'MV Padang Jaya II', '2026-11-15', '2026-11-17', 'Diterima'),
	(3, 3, 'CONT-2026-1002', 'MV Riau Star', '2026-10-18', '2026-10-20', 'Diterima'),
	(4, 4, 'CONT-2026-1102', 'MV Riau Star II', '2026-11-10', '2026-11-12', 'Diterima'),
	(5, 5, 'CONT-2026-1201', 'MV Riau Star III', '2026-12-05', '2026-12-08', 'Dalam Perjalanan'),
	(6, 6, 'CONT-2026-1103', 'MV Bukittinggi Prima', '2026-11-20', '2026-11-23', 'Diterima'),
	(7, 2, 'CNTR-01', 'MV o', '2026-12-03', '2026-12-03', 'Menunggu Muat');

-- Dumping data for table yoke_ppsi.peran: ~4 rows (approximately)
INSERT INTO `peran` (`id_peran`, `nama_peran`, `deskripsi`) VALUES
	(1, 'Admin', 'Mengelola akun dan data acuan'),
	(2, 'Distributor', 'Mengajukan forecast dan PO serta melaporkan penerimaan, penjualan, dan stok'),
	(3, 'Logistik Pusat', 'Memeriksa forecast, PO, pengiriman, dan klaim'),
	(4, 'SAM', 'Mengesahkan berita acara kerusakan');

-- Dumping data for table yoke_ppsi.produk: ~6 rows (approximately)
INSERT INTO `produk` (`id_produk`, `kode_sku`, `nama_produk`, `harga`, `karton_per_kontainer`, `kategori`, `gambar_produk`) VALUES
	(1, 'YK-CHOCO-001', 'Yoke Choco Milk 250ml', 6500.00, 1200, 'Susu UHT', NULL),
	(2, 'YK-STRAW-002', 'Yoke Strawberry Milk 250ml', 6500.00, 1200, 'Susu UHT', NULL),
	(3, 'YK-VANILA-003', 'Yoke Vanilla Milk 250ml', 6500.00, 1200, 'Susu UHT', NULL),
	(4, 'YK-COFFEE-004', 'Yoke Coffee Latte 250ml', 7500.00, 1000, 'Kopi', NULL),
	(5, 'YK-TEA-005', 'Yoke Lemon Tea 350ml', 5500.00, 1400, 'Teh', NULL),
	(6, 'SKU-006', 'minumanA', 200000.00, 2000, 'Minuman', NULL);

-- Dumping data for table yoke_ppsi.purchase_order: ~7 rows (approximately)
INSERT INTO `purchase_order` (`id_po`, `nomor_po`, `id_forecast`, `tanggal_pengajuan`, `status`, `tanggal_disetujui`, `id_penyetuju`) VALUES
	(1, 'PO-2026-10-0001', 1, '2026-09-30 10:00:00', 'Disetujui', '2026-10-02 09:00:00', 5),
	(2, 'PO-2026-11-0001', 2, '2026-10-28 10:00:00', 'Disetujui', '2026-10-30 09:00:00', 5),
	(3, 'PO-2026-10-0002', 4, '2026-10-01 10:00:00', 'Disetujui', '2026-10-03 09:00:00', 5),
	(4, 'PO-2026-11-0002', 5, '2026-10-27 10:00:00', 'Disetujui', '2026-10-29 09:00:00', 5),
	(5, 'PO-2026-12-0001', 6, '2026-11-20 10:00:00', 'Disetujui', '2026-11-22 10:00:00', 5),
	(6, 'PO-2026-11-0003', 7, '2026-10-29 10:00:00', 'Disetujui', '2026-10-31 10:00:00', 5),
	(7, 'PO-YFI-2026-0001', 10, '2026-11-30 17:33:27', 'Disetujui', '2026-11-30 17:34:25', 5),
	(8, 'PO-YFI-2026-0002', 10, '2026-11-30 17:35:12', 'Draft', NULL, NULL);

-- Dumping data for table yoke_ppsi.sell_in: ~12 rows (approximately)
INSERT INTO `sell_in` (`id_sell_in`, `id_detail_pengiriman`, `nomor_invoice`, `nomor_do`, `jumlah`, `tanggal`) VALUES
	(1, 1, 'INV-2026-10-0001', 'DO-2026-10-0001', 3600, '2026-10-20'),
	(2, 2, 'INV-2026-10-0001', 'DO-2026-10-0001', 2400, '2026-10-20'),
	(3, 3, 'INV-2026-11-0001', 'DO-2026-11-0001', 2400, '2026-11-15'),
	(4, 4, 'INV-2026-11-0001', 'DO-2026-11-0001', 1000, '2026-11-15'),
	(5, 5, 'INV-2026-10-0002', 'DO-2026-10-0002', 4800, '2026-10-18'),
	(6, 6, 'INV-2026-10-0002', 'DO-2026-10-0002', 2400, '2026-10-18'),
	(7, 7, 'INV-2026-11-0002', 'DO-2026-11-0002', 3600, '2026-11-10'),
	(8, 8, 'INV-2026-11-0002', 'DO-2026-11-0002', 1200, '2026-11-10'),
	(9, 9, 'INV-2026-12-0001', 'DO-2026-12-0001', 2000, '2026-12-05'),
	(10, 10, 'INV-2026-12-0001', 'DO-2026-12-0001', 2800, '2026-12-05'),
	(11, 11, 'INV-2026-11-0003', 'DO-2026-11-0003', 2400, '2026-11-20'),
	(12, 12, 'INV-2026-11-0003', 'DO-2026-11-0003', 2800, '2026-11-20');

-- Dumping data for table yoke_ppsi.sell_out: ~170 rows (approximately)
INSERT INTO `sell_out` (`id_sell_out`, `id_distributor`, `id_produk`, `kanal`, `jumlah`, `tanggal`) VALUES
	(1, 1, 1, 'Retail', 150, '2026-10-05'),
	(2, 1, 1, 'General Trade', 200, '2026-10-12'),
	(3, 1, 1, 'Modern Trade', 150, '2026-10-22'),
	(4, 1, 1, 'Retail', 200, '2026-11-03'),
	(5, 1, 1, 'General Trade', 300, '2026-11-11'),
	(6, 1, 1, 'Modern Trade', 300, '2026-11-20'),
	(7, 1, 2, 'Retail', 150, '2026-10-08'),
	(8, 1, 2, 'General Trade', 250, '2026-10-18'),
	(9, 1, 2, 'Retail', 150, '2026-11-05'),
	(10, 1, 2, 'Modern Trade', 150, '2026-11-15'),
	(11, 1, 4, 'Retail', 150, '2026-10-10'),
	(12, 1, 4, 'Retail', 150, '2026-11-04'),
	(13, 1, 4, 'General Trade', 250, '2026-11-14'),
	(14, 2, 2, 'Retail', 200, '2026-10-06'),
	(15, 2, 2, 'General Trade', 250, '2026-10-15'),
	(16, 2, 2, 'Modern Trade', 150, '2026-10-25'),
	(17, 2, 2, 'Retail', 200, '2026-11-07'),
	(18, 2, 2, 'Modern Trade', 300, '2026-11-17'),
	(19, 2, 3, 'General Trade', 200, '2026-10-09'),
	(20, 2, 3, 'Retail', 200, '2026-10-20'),
	(21, 2, 3, 'Retail', 100, '2026-11-08'),
	(22, 2, 3, 'Modern Trade', 200, '2026-11-18'),
	(23, 2, 1, 'Retail', 200, '2026-10-11'),
	(24, 2, 1, 'Retail', 200, '2026-11-06'),
	(25, 2, 1, 'General Trade', 250, '2026-11-13'),
	(26, 2, 1, 'Modern Trade', 250, '2026-11-22'),
	(27, 3, 1, 'Retail', 100, '2026-10-14'),
	(28, 3, 1, 'Retail', 200, '2026-11-09'),
	(29, 3, 1, 'General Trade', 400, '2026-11-19'),
	(30, 3, 5, 'General Trade', 100, '2026-10-16'),
	(31, 3, 5, 'Retail', 200, '2026-11-10'),
	(32, 3, 5, 'Modern Trade', 300, '2026-11-21');

-- Dumping data for table yoke_ppsi.sessions: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.stok_gudang: ~27 rows (approximately)
INSERT INTO `stok_gudang` (`id_stok`, `id_distributor`, `id_produk`, `periode`, `stok_fisik`, `stok_layak_jual`) VALUES
	(1, 1, 1, '2026-09-30', 1000, 1000),
	(2, 1, 1, '2026-10-31', 4060, 4060),
	(3, 1, 1, '2026-11-30', 5660, 5660),
	(4, 1, 2, '2026-09-30', 500, 500),
	(5, 1, 2, '2026-10-31', 2500, 2500),
	(6, 1, 2, '2026-11-30', 2200, 2200),
	(7, 1, 4, '2026-09-30', 300, 300),
	(8, 1, 4, '2026-10-31', 150, 150),
	(9, 1, 4, '2026-11-30', 740, 740),
	(10, 2, 2, '2026-09-30', 800, 800),
	(11, 2, 2, '2026-10-31', 5000, 5000),
	(12, 2, 2, '2026-11-30', 4500, 4500),
	(13, 2, 3, '2026-09-30', 500, 500),
	(14, 2, 3, '2026-10-31', 2480, 2480),
	(15, 2, 3, '2026-11-30', 3380, 3380),
	(16, 2, 1, '2026-09-30', 600, 600),
	(17, 2, 1, '2026-10-31', 400, 400),
	(18, 2, 1, '2026-11-30', 3280, 3280),
	(19, 3, 1, '2026-09-30', 500, 500),
	(20, 3, 1, '2026-10-31', 400, 400),
	(21, 3, 1, '2026-11-30', 2200, 2200),
	(22, 3, 5, '2026-09-30', 400, 400),
	(23, 3, 5, '2026-10-31', 300, 300),
	(24, 3, 5, '2026-11-30', 2550, 2550);

-- Dumping data for table yoke_ppsi.tahun_fiskal: ~3 rows (approximately)
INSERT INTO `tahun_fiskal` (`id_tahun_fiskal`, `tanggal_mulai`, `tanggal_selesai`, `status`) VALUES
	(1, '2025-01-01', '2025-12-31', 'Ditutup'),
	(2, '2026-01-01', '2026-12-31', 'Aktif'),
	(3, '2027-01-01', '2027-12-31', 'Aktif');

-- Dumping data for table yoke_ppsi.users: ~0 rows (approximately)

-- Dumping data for table yoke_ppsi.wilayah: ~4 rows (approximately)
INSERT INTO `wilayah` (`id_wilayah`, `nama_wilayah`) VALUES
	(1, 'Sumatera Barat'),
	(2, 'Riau'),
	(3, 'Jambi'),
	(4, 'Sumatera Utara');

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;
