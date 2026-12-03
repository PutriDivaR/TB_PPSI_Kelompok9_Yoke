-- =====================================================================
-- PATCH SKEMA MODUL KLAIM & RETUR (Desember 2026)  |  Database: yoke_ppsi  |  MySQL 8.x
-- Hasil wawancara lanjutan 28 November 2026:
--   * Stock Take Form ditandatangani dua pihak: Sales Area Manager dan perwakilan distributor.
--   * Dokumen yang dulu disebut Berita Acara Kerusakan (BAK-) kini bernomor Stock Take Form (STF-).
-- Hanya menambah kolom NULL dan mengganti prefiks nomor dokumen; tidak menghapus data.
-- Jalankan sekali:  mysql -u root yoke_ppsi < database/schema/patch_2026_12_klaim.sql
-- Periksa hasilnya:  php artisan yoke:database-check
-- =====================================================================
USE yoke_ppsi;

ALTER TABLE `berita_acara_kerusakan`
  ADD COLUMN `nama_penandatangan_distributor` VARCHAR(150) NULL AFTER `status`,
  ADD COLUMN `tanda_tangan_distributor` VARCHAR(255) NULL AFTER `nama_penandatangan_distributor`;

UPDATE `berita_acara_kerusakan`
  SET `nomor_bak` = CONCAT('STF-', SUBSTRING(`nomor_bak`, 5))
  WHERE `nomor_bak` LIKE 'BAK-%';
