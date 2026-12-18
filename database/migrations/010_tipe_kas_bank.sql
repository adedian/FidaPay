-- ============================================================================
--  Migrasi 010 — Tipe sumber dana: Kas atau Bank (rekening)
--  Hanya MENAMBAH kolom bank_accounts.account_type; data lama tidak dihapus/diubah (semua rekening lama otomatis bertipe 'bank').
--  Menambahkan satu sumber dana bawaan "Kas" (tipe kas) bila belum ada, agar Kas langsung dapat dipilih di Pembayaran.
--  Aman dijalankan ulang (cek kolom/baris sebelum menambah).
-- ============================================================================

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bank_accounts' AND COLUMN_NAME = 'account_type');
SET @ddl := IF(@has_col = 0,
  "ALTER TABLE `bank_accounts` ADD COLUMN `account_type` ENUM('bank','kas') NOT NULL DEFAULT 'bank' COMMENT 'kas = uang tunai, bank = rekening bank' AFTER `name`",
  'SELECT 1');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;

INSERT INTO `bank_accounts` (`name`, `account_type`, `is_active`)
SELECT 'Kas', 'kas', 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `bank_accounts` WHERE `account_type` = 'kas')
  AND NOT EXISTS (SELECT 1 FROM `bank_accounts` WHERE `name` = 'Kas');

INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('010_tipe_kas_bank');
