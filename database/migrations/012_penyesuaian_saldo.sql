-- ============================================================================
--  Migrasi 012 — Atur saldo Kas / Rekening (saldo awal & penyesuaian)
--  Saldo = total pembayaran diterima (belum dibatalkan) + total penyesuaian. Tabel baru; tidak ada data yang diubah/dihapus.
--  amount bertanda: positif = menambah saldo, negatif = mengurangi. Aman dijalankan ulang.
-- ============================================================================
CREATE TABLE IF NOT EXISTS `account_adjustments` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `account_id` INT UNSIGNED NOT NULL,
  `amount`     BIGINT NOT NULL COMMENT 'bertanda: + tambah saldo, - kurangi saldo',
  `kind`       ENUM('atur','tambah','kurang') NOT NULL DEFAULT 'tambah' COMMENT 'cara pengisian di layar: atur saldo menjadi / tambah / kurangi',
  `adj_date`   DATE NOT NULL,
  `note`       VARCHAR(150) NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_adj_account` (`account_id`, `adj_date`),
  CONSTRAINT `chk_adj_amount` CHECK (`amount` <> 0),
  CONSTRAINT `fk_adj_account` FOREIGN KEY (`account_id`) REFERENCES `bank_accounts` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('012_penyesuaian_saldo');
