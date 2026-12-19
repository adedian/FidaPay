-- ============================================================================
--  Migrasi 013 — Hapus transaksi pembayaran (soft delete + jejak audit)
--  Hanya MENAMBAH tiga kolom pada payment_receipts; tidak ada data yang diubah atau dihapus. Aman dijalankan ulang.
--
--  Transaksi yang dihapus: deleted_at/deleted_by/delete_reason terisi. Aplikasi juga menandainya sebagai dibatalkan
--  (voided_at) dan men-soft-delete detail pembayarannya, sehingga sisa tagihan otomatis kembali dan saldo kas/rekening
--  tidak lagi menghitungnya. Baris tetap ada di database sebagai jejak (dan dicatat di Audit Log), tetapi tidak
--  tampil lagi di daftar/detail/cetak.
-- ============================================================================

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_receipts' AND COLUMN_NAME = 'deleted_at');
SET @ddl := IF(@has_col = 0,
  "ALTER TABLE `payment_receipts`
     ADD COLUMN `deleted_at`    DATETIME NULL COMMENT 'terisi = transaksi dihapus (disembunyikan dari aplikasi)' AFTER `void_reason`,
     ADD COLUMN `deleted_by`    INT UNSIGNED NULL AFTER `deleted_at`,
     ADD COLUMN `delete_reason` VARCHAR(255) NULL AFTER `deleted_by`,
     ADD KEY `idx_receipt_deleted` (`deleted_at`)",
  'SELECT 1');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;

INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('013_hapus_transaksi');
