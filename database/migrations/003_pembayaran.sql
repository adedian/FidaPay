-- ============================================================================
--  Migrasi 003 — Modul Pembayaran (SPP, Antar Jemput, Lain-lain)
--  Hanya MENAMBAH tabel baru; tabel & data lama (santri, tabungan, dst.) tidak disentuh.
--  Aman dijalankan ulang (CREATE TABLE IF NOT EXISTS, INSERT IGNORE).
--
--  payments              transaksi pembayaran (satu santri, satu nomor transaksi)
--  payment_items         komponen tagihan dalam satu transaksi (kategori, periode, nominal tagihan)
--  payment_installments  riwayat pembayaran/cicilan per komponen (sumber kebenaran nominal dibayar)
--  payment_sequences     penomoran PAY-YYYYMMDD-NNNN yang atomik
-- ============================================================================

CREATE TABLE IF NOT EXISTS `payments` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_code` VARCHAR(25) NOT NULL COMMENT 'PAY-YYYYMMDD-NNNN',
  `student_id`   INT UNSIGNED NOT NULL,
  `payment_date` DATE NOT NULL,
  `jenjang`      ENUM('TK','SD') NOT NULL COMMENT 'snapshot saat transaksi dibuat',
  `kelas`        VARCHAR(20) NOT NULL COMMENT 'snapshot saat transaksi dibuat',
  `notes`        VARCHAR(255) NULL,
  `created_by`   INT UNSIGNED NOT NULL,
  `updated_by`   INT UNSIGNED NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`   DATETIME NULL COMMENT 'soft delete',
  `deleted_by`   INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pay_code` (`payment_code`),
  KEY `idx_pay_student_date` (`student_id`,`payment_date`,`id`),
  KEY `idx_pay_date` (`payment_date`),
  KEY `idx_pay_deleted` (`deleted_at`),
  KEY `idx_pay_created_by` (`created_by`),
  CONSTRAINT `fk_pay_student`    FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_pay_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_pay_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_items` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_id`   BIGINT UNSIGNED NOT NULL,
  `category`     ENUM('spp','antar_jemput','lainnya') NOT NULL,
  `period_month` TINYINT UNSIGNED NULL COMMENT 'SPP & antar jemput',
  `period_year`  SMALLINT UNSIGNED NULL COMMENT 'SPP & antar jemput',
  `description`  VARCHAR(150) NULL COMMENT 'jenis antar jemput / nama pembayaran lain-lain',
  `notes`        VARCHAR(255) NULL,
  `amount_due`   BIGINT UNSIGNED NOT NULL COMMENT 'nominal tagihan (rupiah)',
  `dup_key`      VARCHAR(100) NULL COMMENT 'kunci anti-duplikasi tagihan (SPP/antar jemput); NULL bila dihapus atau kategori lain-lain',
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`   DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pitem_dup` (`dup_key`),
  KEY `idx_pitem_payment` (`payment_id`,`deleted_at`),
  KEY `idx_pitem_period` (`category`,`period_year`,`period_month`),
  CONSTRAINT `chk_pitem_due`   CHECK (`amount_due` > 0),
  CONSTRAINT `chk_pitem_month` CHECK (`period_month` IS NULL OR `period_month` BETWEEN 1 AND 12),
  CONSTRAINT `fk_pitem_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_installments` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id`    BIGINT UNSIGNED NOT NULL,
  `paid_at`    DATE NOT NULL,
  `amount`     BIGINT UNSIGNED NOT NULL COMMENT 'rupiah, integer',
  `note`       VARCHAR(255) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pinst_item` (`item_id`,`deleted_at`),
  KEY `idx_pinst_date` (`paid_at`),
  CONSTRAINT `chk_pinst_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_pinst_item`       FOREIGN KEY (`item_id`)    REFERENCES `payment_items` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_pinst_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)         ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_sequences` (
  `seq_date` DATE NOT NULL,
  `last_no`  INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`seq_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `sync_state` (`scope`,`revision`) VALUES ('payments',1);
