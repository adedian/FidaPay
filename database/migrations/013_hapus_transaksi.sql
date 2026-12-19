-- ============================================================================
--  Migrasi 013 — Hapus transaksi pembayaran (soft delete + jejak audit)
--  Hanya MENAMBAH tiga kolom pada payment_receipts; tidak ada data yang diubah atau dihapus. Aman dijalankan ulang.
--
--  Transaksi yang dihapus: deleted_at/deleted_by/delete_reason terisi. Aplikasi juga menandainya sebagai dibatalkan
--  (voided_at) dan men-soft-delete detail pembayarannya, sehingga sisa tagihan otomatis kembali dan saldo kas/rekening
--  tidak lagi menghitungnya. Baris tetap ada di database sebagai jejak (dan dicatat di Audit Log), tetapi tidak
--  tampil lagi di daftar/detail/cetak.
-- ============================================================================

-- Catatan teknis: sengaja TIDAK memakai information_schema + PREPARE untuk memeriksa kolom. Pola itu membuat MariaDB 10.4
-- (XAMPP) crash (segfault pada SELECT ... FROM information_schema.COLUMNS di dalam SET @var). Sebagai gantinya tiap kolom/indeks
-- ditambahkan dengan ALTER biasa; bila sudah ada, server menjawab galat 1060/1061 dan pemberjalan migrasi
-- (tools/migrate.php dan migrasi-013.php hosting) melewatinya, sehingga aman dijalankan ulang.
ALTER TABLE `payment_receipts` ADD COLUMN `deleted_at`    DATETIME NULL COMMENT 'terisi = transaksi dihapus (disembunyikan dari aplikasi)' AFTER `void_reason`;
ALTER TABLE `payment_receipts` ADD COLUMN `deleted_by`    INT UNSIGNED NULL AFTER `deleted_at`;
ALTER TABLE `payment_receipts` ADD COLUMN `delete_reason` VARCHAR(255) NULL AFTER `deleted_by`;
ALTER TABLE `payment_receipts` ADD KEY `idx_receipt_deleted` (`deleted_at`);

INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('013_hapus_transaksi');
