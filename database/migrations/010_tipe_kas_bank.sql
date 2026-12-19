-- ============================================================================
--  Migrasi 010 — Tipe sumber dana: Kas atau Bank (rekening)
--  Hanya MENAMBAH kolom bank_accounts.account_type; data lama tidak dihapus/diubah (semua rekening lama otomatis bertipe 'bank').
--  Menambahkan satu sumber dana bawaan "Kas" (tipe kas) bila belum ada, agar Kas langsung dapat dipilih di Pembayaran.
--  Aman dijalankan ulang: kolom ditambah dengan ALTER biasa (galat 1060 "kolom sudah ada" dilewati pemberjalan migrasi);
--  baris Kas hanya ditambah bila belum ada. Sengaja TIDAK memakai information_schema + PREPARE: pola itu membuat
--  MariaDB 10.4 (XAMPP) crash.
-- ============================================================================

ALTER TABLE `bank_accounts` ADD COLUMN `account_type` ENUM('bank','kas') NOT NULL DEFAULT 'bank' COMMENT 'kas = uang tunai, bank = rekening bank' AFTER `name`;

INSERT INTO `bank_accounts` (`name`, `account_type`, `is_active`)
SELECT 'Kas', 'kas', 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `bank_accounts` WHERE `account_type` = 'kas')
  AND NOT EXISTS (SELECT 1 FROM `bank_accounts` WHERE `name` = 'Kas');

INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('010_tipe_kas_bank');
