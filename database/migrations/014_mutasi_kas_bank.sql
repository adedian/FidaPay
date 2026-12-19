-- ============================================================================
--  Migrasi 014 — Mutasi Kas & Bank (pemasukan / pengeluaran) + saldo awal
--  Konsep seperti Mutasi Bank di Cashflow: tiap kas/rekening punya SALDO AWAL, lalu mutasi masuk/keluar.
--    Saldo = saldo awal + pembayaran santri (masuk, otomatis) + pemasukan lain − pengeluaran ± penyesuaian saldo.
--  Hanya MENAMBAH kolom/tabel; tidak ada data yang diubah atau dihapus. Aman dijalankan ulang
--  (kolom/indeks yang sudah ada dilewati pemberjalan migrasi). Tidak memakai information_schema (crash di MariaDB 10.4 XAMPP).
-- ============================================================================

ALTER TABLE `bank_accounts` ADD COLUMN `opening_balance` BIGINT NOT NULL DEFAULT 0 COMMENT 'saldo awal (rupiah) sebelum ada mutasi tercatat' AFTER `account_holder`;
ALTER TABLE `bank_accounts` ADD COLUMN `opening_date` DATE NULL COMMENT 'tanggal saldo awal' AFTER `opening_balance`;

CREATE TABLE IF NOT EXISTS `account_mutations` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `voucher_code` VARCHAR(25)  NOT NULL COMMENT 'BM-YYYYMM-NNN (masuk) / BK-YYYYMM-NNN (keluar)',
  `account_id`   INT UNSIGNED NOT NULL,
  `direction`    ENUM('in','out') NOT NULL COMMENT 'in = pemasukan, out = pengeluaran',
  `mut_date`     DATE NOT NULL,
  `amount`       BIGINT UNSIGNED NOT NULL,
  `category`     VARCHAR(60)  NULL COMMENT 'mis. Donasi, Gaji, Listrik, ATK',
  `party`        VARCHAR(120) NULL COMMENT 'pihak: sumber (masuk) atau penerima (keluar)',
  `description`  VARCHAR(255) NOT NULL,
  `ref_no`       VARCHAR(60)  NULL COMMENT 'nomor referensi / lampiran',
  `note`         VARCHAR(255) NULL,
  `request_key`  VARCHAR(64)  NULL COMMENT 'token sekali pakai dari form: mencegah catatan ganda saat klik dua kali',
  `created_by`   INT UNSIGNED NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_by`   INT UNSIGNED NULL,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `voided_at`    DATETIME NULL COMMENT 'terisi = dibatalkan (riwayat tetap ada, tidak dihitung ke saldo)',
  `voided_by`    INT UNSIGNED NULL,
  `void_reason`  VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mut_code` (`voucher_code`),
  UNIQUE KEY `uq_mut_key` (`request_key`),
  KEY `idx_mut_account_date` (`account_id`, `mut_date`),
  KEY `idx_mut_date` (`mut_date`),
  KEY `idx_mut_voided` (`voided_at`),
  CONSTRAINT `chk_mut_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_mut_account` FOREIGN KEY (`account_id`) REFERENCES `bank_accounts` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mutation_sequences` (
  `prefix`  CHAR(2) NOT NULL COMMENT 'BM / BK',
  `ym`      CHAR(6) NOT NULL COMMENT 'YYYYMM',
  `last_no` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`prefix`, `ym`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('014_mutasi_kas_bank');
